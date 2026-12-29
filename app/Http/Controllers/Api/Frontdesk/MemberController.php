<?php

namespace App\Http\Controllers\Api\Frontdesk;

use App\Domain\Memberships\FamilyMembershipService;
use App\Domain\Memberships\MemberCardService;
use App\Http\Controllers\Controller;
use App\Models\BadgeTemplate;
use App\Models\PhysicalCard;
use App\Models\Registration;
use App\Models\RegistrationSubscriber;
use App\Models\TenantMembership;
use App\Support\CurrentTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ledenmodule — werkt volledig op TenantMembership + Account.
 * De legacy members-tabel wordt niet meer aangeraakt.
 */
class MemberController extends Controller
{
    public function index(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $search           = trim((string) $request->input('search', ''));
        $selectedStatuses = $this->normalizeStatuses($request->input('selected_statuses', []));
        $days             = max(1, (int) $request->input('expiring_within_days', 30));

        $today    = now()->startOfDay();
        $soonDate = now()->copy()->startOfDay()->addDays($days);

        $query = TenantMembership::query()
            ->where('tenant_memberships.tenant_id', $currentTenant->id())
            ->with(['account:id,first_name,last_name,email,phone,birth_date,created_at', 'family'])
            ->withCount('familyMembers');

        if ($search !== '' && preg_match('/^PDL-(\d+)$/i', $search, $code)) {
            // Persoonlijke QR van "lid worden" (/join): PDL-{tenant_membership_id}
            $query->whereKey((int) $code[1]);
        } elseif ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('rfid_uid', 'like', '%' . $search . '%')
                  ->orWhereHas('account', fn (Builder $aq) => $aq
                      ->where('first_name', 'like', '%' . $search . '%')
                      ->orWhere('last_name', 'like', '%' . $search . '%')
                      ->orWhereRaw("concat(first_name, ' ', last_name) like ?", ['%' . $search . '%'])
                      ->orWhere('email', 'like', '%' . $search . '%')
                  );
            });
        }

        $this->applyStatusFilter($query, $selectedStatuses, $today, $soonDate);

        $memberships = $query
            ->orderByRaw('membership_ends_at is null')
            ->orderBy('membership_ends_at', 'asc')
            ->orderByRaw('(select last_name from accounts where accounts.id = tenant_memberships.account_id) asc')
            ->get();

        $membershipIds = $memberships->pluck('id')->all();
        $accountIds    = $memberships->pluck('account_id')->filter()->unique()->values()->all();

        $playStats = $this->playStatsQuery($currentTenant)
            ->whereIn('rs.account_id', $accountIds)
            ->get()
            ->keyBy('account_id');

        $cards = PhysicalCard::query()
            ->where('tenant_id', $currentTenant->id())
            ->where('card_type', PhysicalCard::TYPE_MEMBER)
            ->where('holder_type', PhysicalCard::TYPE_MEMBER)
            ->whereIn('holder_id', $membershipIds)
            ->with('badgeTemplate:id,name,template_type,is_default,description')
            ->orderByDesc('id')
            ->get()
            ->groupBy('holder_id')
            ->map(fn ($group) => $group->first());

        $base = fn () => TenantMembership::query()->where('tenant_id', $currentTenant->id());

        $summary = [
            'total'         => ($base)()->count(),
            'none'          => ($base)()->where('is_active', false)->whereNull('membership_ends_at')->count(),
            'active'        => ($base)()->where('is_active', true)->whereDate('membership_ends_at', '>', $soonDate)->count(),
            'expiring_soon' => ($base)()->where('is_active', true)
                ->whereDate('membership_ends_at', '>=', $today)
                ->whereDate('membership_ends_at', '<=', $soonDate)
                ->count(),
            'expired'       => ($base)()
                ->where(fn ($q) => $q
                    ->where(fn ($a) => $a->where('is_active', false)->whereNotNull('membership_ends_at'))
                    ->orWhere(fn ($b) => $b->where('is_active', true)->whereDate('membership_ends_at', '<', $today))
                )->count(),
        ];

        return response()->json([
            'data' => [
                'summary'                => $summary,
                'member_badge_templates' => $this->badgeTemplates($currentTenant),
                'members'                => $memberships->map(fn (TenantMembership $m) => $this->mapMembership(
                    $m, $today, $soonDate,
                    $playStats->get($m->account_id),
                    $cards->get($m->id),
                ))->values(),
            ],
        ]);
    }

    public function update(Request $request, CurrentTenant $currentTenant, TenantMembership $tenantMembership): JsonResponse
    {
        abort_unless((int) $tenantMembership->tenant_id === (int) $currentTenant->id(), 404);

        $today   = now()->startOfDay();
        $actorId = $request->attributes->get('frontdesk_user')?->id;

        $data = $request->validate([
            'first_name'           => ['sometimes', 'required', 'string', 'max:255'],
            'last_name'            => ['sometimes', 'required', 'string', 'max:255'],
            'membership_type'      => ['sometimes', 'nullable', 'in:adult,student,family'],
            'rfid_uid'             => ['sometimes', 'nullable', 'string', 'max:100'],
            'membership_starts_at' => ['sometimes', 'nullable', 'date'],
            'membership_ends_at'   => ['sometimes', 'nullable', 'date'],
            'is_active'            => ['sometimes', 'boolean'],
            'badge_template_id'    => ['sometimes', 'nullable', 'integer'],
        ]);

        // Familieabonnement
        if ($tenantMembership->isFamilyMember()) {
            // geldigheid van een gezinslid volgt altijd het hoofd
            unset($data['membership_starts_at'], $data['membership_ends_at'], $data['is_active']);

            if (($data['membership_type'] ?? null) === TenantMembership::TYPE_FAMILY) {
                return response()->json(['message' => 'Een gezinslid kan zelf geen familieabonnement hebben. Haal het eerst uit het gezin.'], 422);
            }
        }

        if ($tenantMembership->isFamilyHead()
            && array_key_exists('membership_type', $data)
            && $data['membership_type'] !== TenantMembership::TYPE_FAMILY
            && $tenantMembership->familyMembers()->exists()) {
            return response()->json(['message' => 'Dit familieabonnement heeft nog gezinsleden. Haal die eerst uit het gezin.'], 422);
        }

        // RFID: spaties/enter van de scanner weg, en dubbel gebruik netjes melden
        // i.p.v. een databasefout (unieke sleutel per tenant) → "Server Error".
        if (array_key_exists('rfid_uid', $data)) {
            $data['rfid_uid'] = trim((string) ($data['rfid_uid'] ?? '')) ?: null;

            if ($data['rfid_uid'] !== null) {
                $conflict = $this->rfidConflict($currentTenant, $tenantMembership, $data['rfid_uid'], $actorId);
                if ($conflict !== null) {
                    return response()->json(['message' => $conflict, 'errors' => ['rfid_uid' => [$conflict]]], 422);
                }
            }
        }

        try {
            $this->saveMembershipUpdate($tenantMembership, $data, $currentTenant, $actorId);
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e) && array_key_exists('rfid_uid', $data)) {
                report($e);
                $message = sprintf('RFID-kaart %s is al in gebruik. Kies een andere kaart of haal ze eerst weg bij de huidige houder.', $data['rfid_uid'] ?? '');
                return response()->json(['message' => $message, 'errors' => ['rfid_uid' => [$message]]], 422);
            }
            throw $e;
        }

        return response()->json(['data' => $this->loadMembership($tenantMembership->fresh(), $currentTenant, $today)]);
    }

    private function saveMembershipUpdate(TenantMembership $tenantMembership, array $data, CurrentTenant $currentTenant, ?int $actorId): void
    {
        DB::transaction(function () use ($tenantMembership, $data, $currentTenant, $actorId) {
            // De naam hoort bij het account; eerst bewaren, want syncCard() zet ze op het kaartlabel.
            $name = array_intersect_key($data, array_flip(['first_name', 'last_name']));
            if (! empty($name)) {
                $tenantMembership->account?->update($name);
            }

            $fill = [];
            if (array_key_exists('membership_type', $data))      $fill['membership_type']      = $data['membership_type'] ?? $tenantMembership->membership_type;
            if (array_key_exists('rfid_uid', $data))             $fill['rfid_uid']             = $data['rfid_uid'] ?: null;
            if (array_key_exists('membership_starts_at', $data)) $fill['membership_starts_at'] = $data['membership_starts_at'];
            if (array_key_exists('membership_ends_at', $data))   $fill['membership_ends_at']   = $data['membership_ends_at'];
            if (array_key_exists('is_active', $data))            $fill['is_active']            = $data['is_active'];

            if (! empty($fill)) {
                $tenantMembership->update($fill);
            }

            if (array_key_exists('badge_template_id', $data) || array_key_exists('rfid_uid', $data)) {
                $this->syncCard($tenantMembership->fresh(), $currentTenant, $actorId, $data['badge_template_id'] ?? null);
            } elseif ($tenantMembership->fresh()->is_active) {
                // bv. "Omzetten naar gezin": zorg dat er een kaart klaarstaat
                app(MemberCardService::class)->ensureCard($tenantMembership->fresh(), $actorId);
            }

            // hoofd van een gezin: geldigheid doorzetten naar de gezinsleden
            app(FamilyMembershipService::class)->syncValidity($tenantMembership->fresh());
        });
    }

    /**
     * Controleert of een RFID-UID al bij een ander lid of een andere kaart hoort.
     * Geeft een foutboodschap terug, of null als de UID vrij is (of vrijgemaakt).
     * Oude member-kaarten die niet meer in omloop zijn (geblokkeerd/ingetrokken/
     * teruggegeven, of waarvan het abonnement niet meer bestaat) geven hun UID vrij.
     */
    private function rfidConflict(CurrentTenant $currentTenant, TenantMembership $membership, string $uid, ?int $actorId): ?string
    {
        $otherMembership = TenantMembership::query()
            ->where('tenant_id', $currentTenant->id())
            ->where('rfid_uid', $uid)
            ->where('id', '!=', $membership->id)
            ->first();

        if ($otherMembership) {
            $name = trim((string) $otherMembership->full_name) ?: 'onbekend';
            return sprintf('RFID-kaart %s is al gekoppeld aan lid #%d (%s). Haal de kaart daar eerst weg.', $uid, $otherMembership->id, $name);
        }

        $cards = PhysicalCard::query()
            ->where('tenant_id', $currentTenant->id())
            ->where('rfid_uid', $uid)
            ->get();

        foreach ($cards as $card) {
            $isMemberCard = $card->card_type === PhysicalCard::TYPE_MEMBER && $card->holder_type === PhysicalCard::TYPE_MEMBER;

            // eigen kaart van dit lid: syncCard() werkt die bij
            if ($isMemberCard && (int) $card->holder_id === (int) $membership->id) {
                continue;
            }

            $holderGone = $isMemberCard && ! TenantMembership::query()->whereKey($card->holder_id)->exists();
            $outOfUse   = in_array($card->status, [PhysicalCard::STATUS_BLOCKED, PhysicalCard::STATUS_RETIRED, PhysicalCard::STATUS_RETURNED], true);

            if ($isMemberCard && ($holderGone || $outOfUse)) {
                // oude kaart: UID vrijgeven zodat de fysieke kaart herbruikt kan worden
                $card->forceFill([
                    'rfid_uid'   => sprintf('OLD-%d-%s', $card->id, $uid),
                    'status'     => $holderGone ? PhysicalCard::STATUS_RETIRED : $card->status,
                    'updated_by' => $actorId,
                ])->save();
                continue;
            }

            $what = match ($card->card_type) {
                PhysicalCard::TYPE_VOUCHER => 'een cadeaubon-kaart',
                PhysicalCard::TYPE_STAFF   => 'een personeelskaart',
                default                    => 'een andere ledenkaart',
            };
            $label = $card->label ?: ('kaart #' . $card->id);

            return sprintf('RFID-kaart %s is al in gebruik als %s (%s). Gebruik een andere kaart of pas die kaart eerst aan.', $uid, $what, $label);
        }

        return null;
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $driverCode === 1062                                   // MySQL/MariaDB duplicate entry
            || $sqlState === '23505'                                 // PostgreSQL
            || str_contains($e->getMessage(), 'UNIQUE constraint');  // SQLite
    }

    public function renew(CurrentTenant $currentTenant, TenantMembership $tenantMembership): JsonResponse
    {
        abort_unless((int) $tenantMembership->tenant_id === (int) $currentTenant->id(), 404);

        $today = now()->startOfDay();

        if ($tenantMembership->isFamilyMember()) {
            return response()->json([
                'message' => sprintf('Dit lid hoort bij een familieabonnement. Verleng het hoofdabonnement (#%d).', $tenantMembership->family_membership_id),
            ], 422);
        }

        $newStart = $tenantMembership->membership_ends_at && $tenantMembership->membership_ends_at->greaterThanOrEqualTo($today)
            ? $tenantMembership->membership_ends_at->copy()->addDay()
            : $today->copy();

        $tenantMembership->update([
            'membership_starts_at' => $newStart->toDateString(),
            'membership_ends_at'   => $newStart->copy()->addYear()->toDateString(),
            'is_active'            => true,
        ]);

        app(FamilyMembershipService::class)->syncValidity($tenantMembership->fresh());

        return response()->json(['data' => $this->loadMembership($tenantMembership->fresh(), $currentTenant, $today)]);
    }

    public function toggleAttendance(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $data = $request->validate([
            'membership_id' => ['nullable', 'integer'],
            'query'         => ['nullable', 'string', 'max:255'],
        ]);

        $membership = null;

        if (! empty($data['membership_id'])) {
            $membership = TenantMembership::query()
                ->where('tenant_id', $currentTenant->id())
                ->with('account')
                ->find($data['membership_id']);
        }

        if (! $membership && ! empty($data['query'])) {
            $search = trim((string) $data['query']);
            $membership = TenantMembership::query()
                ->where('tenant_id', $currentTenant->id())
                ->where(fn (Builder $q) => $q
                    ->where('rfid_uid', 'like', '%' . $search . '%')
                    ->orWhereHas('account', fn (Builder $aq) => $aq
                        ->where('first_name', 'like', '%' . $search . '%')
                        ->orWhere('last_name', 'like', '%' . $search . '%')
                        ->orWhereRaw("concat(first_name, ' ', last_name) like ?", ['%' . $search . '%'])
                        ->orWhere('email', 'like', '%' . $search . '%')
                    )
                )
                ->with('account')
                ->first();
        }

        if (! $membership) {
            return response()->json(['message' => 'Geen lid gevonden.'], 404);
        }

        $today  = now()->startOfDay();
        $endsAt = $membership->membership_ends_at?->copy()->startOfDay();

        if (! $membership->is_active || ! $endsAt || $endsAt->lt($today)) {
            return response()->json([
                'message' => 'Dit lid heeft geen actief abonnement.',
                'member'  => $this->loadMembership($membership, $currentTenant, $today),
            ], 422);
        }

        $actorId = $request->attributes->get('frontdesk_user')?->id;

        $result = DB::transaction(function () use ($membership, $currentTenant, $actorId) {
            TenantMembership::query()->where('id', $membership->id)->lockForUpdate()->first();

            $open = Registration::query()
                ->where('tenant_id', $currentTenant->id())
                ->where('is_member', true)
                ->where('account_id', $membership->account_id)
                ->where('status', Registration::STATUS_CHECKED_IN)
                ->whereDate('checked_in_at', now()->toDateString())
                // enkel het eigen lidbezoek (1 persoon), geen groep van abonnees
                ->whereRaw('COALESCE(participants_children, 0) + COALESCE(participants_adults, 0) + COALESCE(participants_supervisors, 0) <= 1')
                ->latest('id')
                ->first();

            if ($open) {
                $paid = ($open->bill_total_cents ?? 0) > 0;
                $open->update([
                    'status'         => $paid ? Registration::STATUS_CHECKED_OUT : Registration::STATUS_PAID,
                    'checked_out_at' => now(),
                    'checked_out_by' => $actorId,
                    'updated_by'     => $actorId,
                    'played_minutes' => $open->checked_in_at ? max(0, $open->checked_in_at->diffInMinutes(now())) : 0,
                ]);
                return ['registration' => $open->fresh(), 'action' => 'checked_out'];
            }

            // Zit dit lid vandaag al als abonnee in een ingecheckte groep?
            // Dan geen apart lidbezoek aanmaken.
            $group = Registration::query()
                ->where('tenant_id', $currentTenant->id())
                ->where('status', Registration::STATUS_CHECKED_IN)
                ->whereDate('checked_in_at', now()->toDateString())
                ->whereHas('subscribers', fn (Builder $q) => $q->where('tenant_membership_id', $membership->id))
                ->latest('id')
                ->first();

            if ($group) {
                return ['registration' => $group, 'action' => 'in_group'];
            }

            $scope        = RegistrationSubscriber::scopeForMembershipType($membership->membership_type);
            $account      = $membership->account;
            $registration = Registration::query()->create([
                'tenant_id'               => $currentTenant->id(),
                'name'                    => trim(($account?->first_name ?? '') . ' ' . ($account?->last_name ?? '')),
                'email'                   => $account?->email,
                'postal_code'             => $account?->postal_code,
                'municipality'            => $account?->city,
                'event_date'              => now()->toDateString(),
                'event_time'              => now()->format('H:i'),
                'participants_children'   => $scope === RegistrationSubscriber::SCOPE_CHILDREN ? 1 : 0,
                'participants_adults'     => $scope === RegistrationSubscriber::SCOPE_ADULTS ? 1 : 0,
                'participants_supervisors' => 0,
                'comment'                 => 'Lidbezoek',
                'stats'                   => [],
                'status'                  => Registration::STATUS_CHECKED_IN,
                'invoice_requested'       => false,
                'checked_in_at'           => now(),
                'checked_in_by'           => $actorId,
                'created_by'              => $actorId,
                'updated_by'              => $actorId,
                'played_minutes'          => 0,
                'bill_total_cents'        => 0,
                'outside_opening_hours'   => false,
                'is_member'               => true,
                'account_id'              => $membership->account_id,
            ]);

            $registration->subscribers()->create([
                'tenant_id'            => $currentTenant->id(),
                'tenant_membership_id' => $membership->id,
                'account_id'           => $membership->account_id,
                'participant_scope'    => $scope,
            ]);

            return ['registration' => $registration, 'action' => 'checked_in'];
        });

        if ($result['action'] === 'in_group') {
            $group = $result['registration'];

            return response()->json([
                'message' => sprintf(
                    '%s is al ingecheckt als abonnee in de groep "%s" (sinds %s).',
                    $membership->full_name,
                    $group->name,
                    optional($group->checked_in_at)->format('H:i') ?? '?'
                ),
                'member'  => $this->loadMembership($membership->fresh(), $currentTenant, $today),
            ], 422);
        }

        $reg    = $result['registration'];
        $action = $result['action'];
        $isPaid = $action === 'checked_out' && $reg->status === Registration::STATUS_PAID;

        return response()->json([
            'message'      => $action === 'checked_out' ? ($isPaid ? 'Lid uitgecheckt en betaald.' : 'Lid uitgecheckt.') : 'Lid ingecheckt.',
            'action'       => $action,
            'auto_paid'    => $isPaid,
            'member'       => $this->loadMembership($membership->fresh(), $currentTenant, $today),
            'registration' => [
                'id'               => $reg->id,
                'status'           => $reg->status,
                'checked_in_at'    => optional($reg->checked_in_at)?->toIso8601String(),
                'checked_out_at'   => optional($reg->checked_out_at)?->toIso8601String(),
                'played_minutes'   => $reg->played_minutes,
                'bill_total_cents' => $reg->bill_total_cents ?? 0,
                'is_member'        => true,
                'account_id'       => $reg->account_id,
            ],
        ]);
    }

    /**
     * Lichte zoekfunctie voor het abonnee-blok in het registratieformulier.
     * Zoekt op naam/e-mail/RFID (q) of exact op RFID (rfid).
     * is_valid = actief abonnement op de opgegeven datum (standaard vandaag).
     */
    public function subscriberLookup(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $data = $request->validate([
            'q'    => ['nullable', 'string', 'max:255'],
            'rfid' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date'],
        ]);

        $q    = trim((string) ($data['q'] ?? ''));
        $rfid = trim((string) ($data['rfid'] ?? ''));
        $date = ! empty($data['date']) ? Carbon::parse($data['date'])->startOfDay() : now()->startOfDay();

        if ($q === '' && $rfid === '') {
            return response()->json(['data' => []]);
        }

        $query = TenantMembership::query()
            ->where('tenant_id', $currentTenant->id())
            ->with('account:id,first_name,last_name,email');

        if ($rfid !== '') {
            $query->where('rfid_uid', $rfid);
        } else {
            $query->where(function (Builder $w) use ($q) {
                $w->where('rfid_uid', 'like', '%' . $q . '%')
                  ->orWhereHas('account', fn (Builder $aq) => $aq
                      ->where('first_name', 'like', '%' . $q . '%')
                      ->orWhere('last_name', 'like', '%' . $q . '%')
                      ->orWhereRaw("concat(first_name, ' ', last_name) like ?", ['%' . $q . '%'])
                      ->orWhere('email', 'like', '%' . $q . '%')
                  );
            });
        }

        $results = $query
            ->orderByDesc('is_active')
            ->orderByDesc('membership_ends_at')
            ->limit(10)
            ->get()
            ->map(fn (TenantMembership $m) => self::mapSubscriberCandidate($m, $date))
            ->values();

        // Gezinnen van de gevonden leden (voor "Gezin toevoegen")
        $familyIds = $results->pluck('family_membership_id')->filter()->unique()->values();

        $families = TenantMembership::query()
            ->where('tenant_id', $currentTenant->id())
            ->whereIn('id', $familyIds)
            ->where('membership_type', TenantMembership::TYPE_FAMILY)
            ->with(['account:id,first_name,last_name,email', 'familyMembers.account:id,first_name,last_name,email'])
            ->get()
            ->map(function (TenantMembership $head) use ($date) {
                $people = collect([$head])->merge($head->familyMembers);

                return [
                    'head_membership_id' => $head->id,
                    'name'               => app(FamilyMembershipService::class)->familyName($head),
                    'membership_ends_at' => $head->membership_ends_at?->toDateString(),
                    'is_valid'           => self::mapSubscriberCandidate($head, $date)['is_valid'],
                    'members'            => $people->map(fn (TenantMembership $m) => self::mapSubscriberCandidate($m, $date))->values()->all(),
                ];
            })
            ->values();

        return response()->json(['data' => $results, 'families' => $families]);
    }

    /**
     * Compacte voorstelling van een abonnement voor het registratieformulier.
     * Wordt ook door RegistrationController gebruikt.
     */
    public static function mapSubscriberCandidate(TenantMembership $m, Carbon $date): array
    {
        $account = $m->account;
        $endsAt  = $m->membership_ends_at?->copy()->startOfDay();

        return [
            'tenant_membership_id' => $m->id,
            'account_id'           => $m->account_id,
            'full_name'            => trim(($account?->first_name ?? '') . ' ' . ($account?->last_name ?? '')),
            'email'                => $account?->email,
            'membership_type'      => $m->membership_type,
            'participant_scope'    => RegistrationSubscriber::scopeForMembershipType($m->membership_type),
            'membership_ends_at'   => $endsAt?->toDateString(),
            'is_active'            => (bool) $m->is_active,
            'is_valid'             => (bool) $m->is_active && $endsAt !== null && $endsAt->gte($date),
            'expires_soon'         => $endsAt !== null && $endsAt->gte($date) && $date->diffInDays($endsAt, false) <= 14,
            'family_membership_id' => $m->isFamilyHead() ? $m->id : $m->family_membership_id,
            'is_family_head'       => $m->isFamilyHead(),
        ];
    }

    /**
     * Speelstatistieken per account, gebaseerd op alle registraties waarin
     * het lid als abonnee meetelde (eigen lidbezoeken én groepen).
     */
    private function playStatsQuery(CurrentTenant $currentTenant): \Illuminate\Database\Eloquent\Builder
    {
        return Registration::query()
            ->join('registration_subscribers as rs', 'rs.registration_id', '=', 'registrations.id')
            ->selectRaw('rs.account_id as account_id')
            ->selectRaw('MAX(COALESCE(registrations.checked_out_at, registrations.checked_in_at, registrations.created_at)) as last_played_at')
            ->selectRaw('COUNT(DISTINCT COALESCE(registrations.event_date, DATE(registrations.created_at))) as play_days')
            ->selectRaw('SUM(COALESCE(registrations.played_minutes, TIMESTAMPDIFF(MINUTE, registrations.checked_in_at, registrations.checked_out_at), 0)) as play_minutes')
            ->where('registrations.tenant_id', $currentTenant->id())
            ->groupBy('rs.account_id');
    }

    // ------------------------------------------------------------------

    private function mapMembership(TenantMembership $m, Carbon $today, Carbon $soonDate, mixed $playStat = null, ?PhysicalCard $card = null): array
    {
        $account = $m->account;
        $endsAt  = $m->membership_ends_at?->copy()->startOfDay();
        $daysUntilExpiry = $endsAt ? (int) $today->diffInDays($endsAt, false) : null;

        $status = 'none';
        if ($m->is_active && $endsAt) {
            $status = match (true) {
                $endsAt->lt($today)    => 'expired',
                $endsAt->lte($soonDate) => 'expiring',
                default                => 'active',
            };
        } elseif (! $m->is_active && $endsAt?->lt($today)) {
            $status = 'expired';
        }

        $playMinutes = max(0, (int) ($playStat->play_minutes ?? 0));
        $lastPlayed  = ! empty($playStat?->last_played_at) ? Carbon::parse($playStat->last_played_at) : null;

        return [
            'id'                              => $m->id,
            'account_id'                      => $m->account_id,
            'first_name'                      => $account?->first_name,
            'last_name'                       => $account?->last_name,
            'full_name'                       => trim(($account?->first_name ?? '') . ' ' . ($account?->last_name ?? '')),
            'email'                           => $account?->email,
            'phone'                           => $account?->phone,
            'birth_date'                      => $account?->birth_date?->toDateString(),
            'membership_type'                 => $m->membership_type,
            'family_membership_id'            => $m->family_membership_id,
            'is_family_head'                  => $m->isFamilyHead(),
            'family_member_count'             => $m->isFamilyHead() ? (int) ($m->family_members_count ?? $m->familyMembers()->count()) : null,
            'family_name'                     => $m->isFamilyHead()
                ? app(FamilyMembershipService::class)->familyName($m)
                : ($m->family ? app(FamilyMembershipService::class)->familyName($m->family) : null),
            'rfid_uid'                        => $m->rfid_uid,
            'membership_starts_at'            => $m->membership_starts_at?->toDateString(),
            'membership_ends_at'              => $m->membership_ends_at?->toDateString(),
            'membership_started_label'        => $m->membership_starts_at?->format('d/m/Y'),
            'membership_expires_label'        => $m->membership_ends_at?->format('d/m/Y'),
            'days_until_expiry'               => $daysUntilExpiry,
            'status'                          => $status,
            'is_active'                       => (bool) $m->is_active,
            'is_new'                          => $m->created_at && $m->created_at->diffInHours(now()) < 24,
            'last_played_at'                  => $lastPlayed?->toIso8601String(),
            'last_played_label'               => $lastPlayed?->format('d/m/Y H:i') ?: 'Nog niet gespeeld',
            'play_days'                       => (int) ($playStat->play_days ?? 0),
            'play_minutes'                    => $playMinutes,
            'play_hours_label'                => sprintf('%du %02dm', intdiv($playMinutes, 60), $playMinutes % 60),
            'member_badge_template_id'        => $card?->badge_template_id,
            'member_card_id'                  => $card?->id,
            'member_card_label'               => $card?->label,
            'member_card_status'              => $card?->status,
            'member_card_badge_template_name' => $card?->badgeTemplate?->name,
        ];
    }

    private function loadMembership(TenantMembership $m, CurrentTenant $currentTenant, Carbon $today): array
    {
        $m->loadMissing(['account:id,first_name,last_name,email,phone,birth_date,created_at', 'family']);
        $m->loadCount('familyMembers');
        $soonDate = $today->copy()->addDays(30);

        $playStat = $this->playStatsQuery($currentTenant)
            ->where('rs.account_id', $m->account_id)
            ->first();

        $card = PhysicalCard::query()
            ->where('tenant_id', $currentTenant->id())
            ->where('card_type', PhysicalCard::TYPE_MEMBER)
            ->where('holder_type', PhysicalCard::TYPE_MEMBER)
            ->where('holder_id', $m->id)
            ->with('badgeTemplate:id,name,template_type,is_default,description')
            ->latest('id')
            ->first();

        return $this->mapMembership($m, $today, $soonDate, $playStat, $card);
    }

    public function syncCard(TenantMembership $m, CurrentTenant $currentTenant, ?int $actorId, mixed $badgeTemplateId = null): void
    {
        $card = PhysicalCard::query()
            ->where('tenant_id', $currentTenant->id())
            ->where('card_type', PhysicalCard::TYPE_MEMBER)
            ->where('holder_type', PhysicalCard::TYPE_MEMBER)
            ->where('holder_id', $m->id)
            // heeft dit lid al een (oudere) kaart met deze UID, werk dan die bij
            ->when($m->rfid_uid, fn ($q) => $q->orderByRaw('rfid_uid = ? desc', [$m->rfid_uid]))
            ->latest('id')
            ->first();

        $templateId = $badgeTemplateId !== null && $badgeTemplateId !== ''
            ? (int) $badgeTemplateId
            : ($card?->badge_template_id ?: BadgeTemplate::query()
                ->where('tenant_id', $currentTenant->id())
                ->where('template_type', PhysicalCard::TYPE_MEMBER)
                ->orderByDesc('is_default')->orderBy('id')
                ->value('id'));

        $account = $m->account;
        $payload = [
            'tenant_id'         => $currentTenant->id(),
            'card_type'         => PhysicalCard::TYPE_MEMBER,
            'badge_template_id' => $templateId,
            'holder_type'       => PhysicalCard::TYPE_MEMBER,
            'holder_id'         => $m->id,
            'label'             => sprintf('LID #%d - %s', $m->id, trim(($account?->first_name ?? '') . ' ' . ($account?->last_name ?? ''))),
            'rfid_uid'          => $m->rfid_uid ?: sprintf('TMP-MEMBER-%d-%d', $currentTenant->id(), $m->id),
            'status'            => PhysicalCard::STATUS_IN_CIRCULATION,
            'issued_at'         => $card?->issued_at ?? now()->startOfDay(),
            'updated_by'        => $actorId,
        ];

        $card ? $card->fill($payload)->save() : PhysicalCard::query()->create([...$payload, 'created_by' => $actorId]);
    }

    private function badgeTemplates(CurrentTenant $currentTenant): array
    {
        return BadgeTemplate::query()
            ->where('tenant_id', $currentTenant->id())
            ->where('template_type', PhysicalCard::TYPE_MEMBER)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (BadgeTemplate $t) => [
                'id'            => $t->id,
                'name'          => $t->name,
                'description'   => $t->description,
                'is_default'    => (bool) $t->is_default,
                'template_type' => $t->template_type,
                'config_json'   => $t->config_json ?? [],
            ])
            ->values()
            ->all();
    }

    private function normalizeStatuses(mixed $value): array
    {
        if (is_string($value)) {
            $value = array_filter(array_map('trim', explode(',', $value)));
        }
        $allowed = ['none', 'active', 'expiring', 'expired', 'inactive'];
        return collect(is_array($value) ? $value : [])
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => in_array($s, $allowed, true))
            ->unique()->values()->all();
    }

    private function applyStatusFilter(Builder $query, array $statuses, Carbon $today, Carbon $soonDate): void
    {
        if (empty($statuses)) return;

        $query->where(function (Builder $q) use ($statuses, $today, $soonDate) {
            foreach ($statuses as $status) {
                $q->orWhere(function (Builder $sub) use ($status, $today, $soonDate) {
                    match ($status) {
                        'none'     => $sub->where('is_active', false)->whereNull('membership_ends_at'),
                        'active'   => $sub->where('is_active', true)->whereDate('membership_ends_at', '>', $soonDate),
                        'expiring' => $sub->where('is_active', true)
                            ->whereDate('membership_ends_at', '>=', $today)
                            ->whereDate('membership_ends_at', '<=', $soonDate),
                        'expired'  => $sub->where(fn ($x) => $x
                            ->where(fn ($a) => $a->where('is_active', false)->whereNotNull('membership_ends_at'))
                            ->orWhere(fn ($b) => $b->where('is_active', true)->whereDate('membership_ends_at', '<', $today))
                        ),
                        'inactive' => $sub->where('is_active', false),
                        default    => null,
                    };
                });
            }
        });
    }
}
