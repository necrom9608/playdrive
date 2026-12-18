<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\RosterShift;
use App\Models\StaffAbsenceDay;
use App\Models\User;
use App\Services\RosterService;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Verlof in de backoffice:
 *  - aanvragen uit de staff-app goedkeuren of afwijzen;
 *  - zelf verlof invoeren, bewerken of intrekken (meteen goedgekeurd).
 *
 * Per verlof wordt getoond met welke ingeplande shiften het botst. Bij
 * goedkeuren/invoeren kan de medewerker meteen uit die shiften gehaald worden
 * (remove_from_shifts), zodat de plek open komt te staan.
 */
class RosterLeaveController extends Controller
{
    public function __construct(private readonly RosterService $rosters)
    {
    }

    public function index(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $tenantId = (int) $currentTenant->id();

        $query = LeaveRequest::query()
            ->with('staff:id,name')
            ->where('tenant_id', $tenantId);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        // Sorteer: open aanvragen eerst, dan op begindatum (recentste eerst).
        $requests = $query->get()
            ->sortBy([
                fn (LeaveRequest $a, LeaveRequest $b) => ($a->status === LeaveRequest::STATUS_PENDING ? 0 : 1) <=> ($b->status === LeaveRequest::STATUS_PENDING ? 0 : 1),
                fn (LeaveRequest $a, LeaveRequest $b) => $b->start_date?->toDateString() <=> $a->start_date?->toDateString(),
            ])
            ->values();

        $pendingCount = $requests->where('status', LeaveRequest::STATUS_PENDING)->count();

        return response()->json([
            'data'          => $requests->map(fn (LeaveRequest $r) => $this->map($r))->all(),
            'pending_count' => $pendingCount,
            'types'         => $this->types(),
        ]);
    }

    /**
     * Zelf verlof invoeren voor een medewerker → meteen goedgekeurd.
     * Met `dates` (losse dagen) wordt per reeks opeenvolgende dagen één verlof aangemaakt;
     * start_date/end_date worden dan genegeerd.
     */
    public function store(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $tenantId = (int) $currentTenant->id();

        $data  = $this->validateLeave($request, $tenantId, allowDates: true);
        $admin = $request->attributes->get('backoffice_user');

        $ranges = ! empty($data['dates'])
            ? $this->groupDates($data['dates'])
            : [[$data['start_date'], $data['end_date']]];

        [$leaves, $removed] = DB::transaction(function () use ($data, $tenantId, $admin, $ranges) {
            $leaves  = [];
            $removed = 0;

            foreach ($ranges as [$from, $until]) {
                $leave = LeaveRequest::query()->create([
                    'tenant_id'   => $tenantId,
                    'user_id'     => (int) $data['user_id'],
                    'start_date'  => $from,
                    'end_date'    => $until,
                    'type'        => $data['type'],
                    'start_time'  => $data['start_time'] ?? null,
                    'end_time'    => $data['end_time'] ?? null,
                    'reason'      => $data['reason'] ?? null,
                    'status'      => LeaveRequest::STATUS_APPROVED,
                    'source'      => LeaveRequest::SOURCE_BACKOFFICE,
                    'created_by'  => $admin?->id,
                    'reviewed_by' => $admin?->id,
                    'reviewed_at' => now(),
                ]);

                if (! empty($data['remove_from_shifts'])) {
                    $removed += $this->rosters->removeAssignmentsCoveredBy($leave);
                }
                $leaves[] = $leave;
            }

            return [$leaves, $removed];
        });

        $items = array_map(fn (LeaveRequest $l) => $this->map($l->fresh()->load('staff:id,name')), $leaves);

        return response()->json([
            'data'    => $items[0],
            'items'   => $items,
            'removed' => $removed,
        ], 201);
    }

    /** Losse datums → [[van, tot], ...] per reeks opeenvolgende dagen. */
    private function groupDates(array $dates): array
    {
        $dates = array_values(array_unique(array_map(
            fn ($d) => \Carbon\CarbonImmutable::parse($d)->toDateString(), $dates
        )));
        sort($dates);

        $ranges = [];
        foreach ($dates as $d) {
            $last = count($ranges) - 1;
            if ($last >= 0 && \Carbon\CarbonImmutable::parse($ranges[$last][1])->addDay()->toDateString() === $d) {
                $ranges[$last][1] = $d;
            } else {
                $ranges[] = [$d, $d];
            }
        }

        return $ranges;
    }

    /** Verlof bewerken (periode, type, tijden, notitie). Status blijft behouden. */
    public function update(Request $request, CurrentTenant $currentTenant, LeaveRequest $leave): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $tenantId = (int) $currentTenant->id();
        abort_unless((int) $leave->tenant_id === $tenantId, 404);

        $data = $this->validateLeave($request, $tenantId);

        $removed = DB::transaction(function () use ($leave, $data) {
            $leave->update([
                'user_id'    => (int) $data['user_id'],
                'start_date' => $data['start_date'],
                'end_date'   => $data['end_date'],
                'type'       => $data['type'],
                'start_time' => $data['start_time'] ?? null,
                'end_time'   => $data['end_time'] ?? null,
                'reason'     => $data['reason'] ?? null,
            ]);

            return (! empty($data['remove_from_shifts']) && $leave->status === LeaveRequest::STATUS_APPROVED)
                ? $this->rosters->removeAssignmentsCoveredBy($leave->fresh())
                : 0;
        });

        return response()->json([
            'data'    => $this->map($leave->fresh()->load('staff:id,name')),
            'removed' => $removed,
        ]);
    }

    /** Verlof intrekken (status cancelled). Shiften worden niet automatisch teruggezet. */
    public function destroy(CurrentTenant $currentTenant, LeaveRequest $leave): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        abort_unless((int) $leave->tenant_id === (int) $currentTenant->id(), 404);

        $leave->update(['status' => LeaveRequest::STATUS_CANCELLED]);

        return response()->json(['data' => $this->map($leave->fresh()->load('staff:id,name'))]);
    }

    public function approve(Request $request, CurrentTenant $currentTenant, LeaveRequest $leave): JsonResponse
    {
        return $this->review($request, $currentTenant, $leave, LeaveRequest::STATUS_APPROVED);
    }

    public function reject(Request $request, CurrentTenant $currentTenant, LeaveRequest $leave): JsonResponse
    {
        return $this->review($request, $currentTenant, $leave, LeaveRequest::STATUS_REJECTED);
    }

    private function review(Request $request, CurrentTenant $currentTenant, LeaveRequest $leave, string $status): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $tenantId = (int) $currentTenant->id();
        abort_unless((int) $leave->tenant_id === $tenantId, 404);

        $data = $request->validate([
            'review_note'        => ['nullable', 'string', 'max:500'],
            'remove_from_shifts' => ['nullable', 'boolean'],
        ]);

        $admin = $request->attributes->get('backoffice_user');

        $removed = DB::transaction(function () use ($leave, $status, $admin, $data) {
            $leave->update([
                'status'      => $status,
                'reviewed_by' => $admin?->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
            ]);

            return ($status === LeaveRequest::STATUS_APPROVED && ! empty($data['remove_from_shifts']))
                ? $this->rosters->removeAssignmentsCoveredBy($leave)
                : 0;
        });

        return response()->json([
            'data'    => $this->map($leave->fresh()->load('staff:id,name')),
            'removed' => $removed,
        ]);
    }

    private function validateLeave(Request $request, int $tenantId, bool $allowDates = false): array
    {
        $multi = $allowDates && is_array($request->input('dates')) && count($request->input('dates')) > 0;

        $data = $request->validate([
            'user_id'            => ['required', 'integer'],
            'start_date'         => [$multi ? 'nullable' : 'required', 'date'],
            'end_date'           => [$multi ? 'nullable' : 'required', 'date', 'after_or_equal:start_date'],
            'dates'              => ['nullable', 'array', 'max:366'],
            'dates.*'            => ['date'],
            'type'               => ['required', 'string', 'in:' . implode(',', array_keys(StaffAbsenceDay::CODES))],
            'start_time'         => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time'           => ['nullable', 'date_format:H:i', 'required_with:start_time'],
            'reason'             => ['nullable', 'string', 'max:500'],
            'remove_from_shifts' => ['nullable', 'boolean'],
        ]);

        $ok = User::query()->where('id', (int) $data['user_id'])->where('tenant_id', $tenantId)->exists();
        abort_unless($ok, 422, 'Medewerker hoort niet bij deze tenant.');

        return $data;
    }

    private function types(): array
    {
        return collect(StaffAbsenceDay::CODES)
            ->map(fn ($v, $code) => ['code' => $code, 'label' => $v['label'], 'color' => $v['color']])
            ->values()
            ->all();
    }

    private function map(LeaveRequest $r): array
    {
        $conflicts = $this->rosters->shiftsCoveredBy($r)
            ->map(fn (RosterShift $s) => [
                'id'         => $s->id,
                'date'       => $s->date?->toDateString(),
                'date_label' => $s->date
                    ? ucfirst($s->date->locale('nl_BE')->isoFormat('ddd D MMM'))
                    : null,
                'time_label' => substr((string) $s->starts_at, 0, 5) . '–' . substr((string) $s->ends_at, 0, 5),
                'role_name'  => $s->role?->name,
            ])
            ->all();

        return [
            'id'                => $r->id,
            'user_id'           => $r->user_id,
            'staff_name'        => $r->staff?->name ?? ('#' . $r->user_id),
            'start_date'        => $r->start_date?->toDateString(),
            'end_date'          => $r->end_date?->toDateString(),
            'start_time'        => $r->start_time ? substr((string) $r->start_time, 0, 5) : null,
            'end_time'          => $r->end_time ? substr((string) $r->end_time, 0, 5) : null,
            'time_label'        => $r->timeLabel(),
            'type'              => $r->type,
            'type_label'        => $r->typeLabel(),
            'type_color'        => StaffAbsenceDay::CODES[$r->type]['color'] ?? '#64748b',
            'period_label'      => $this->periodLabel($r),
            'days'              => ($r->start_date && $r->end_date)
                ? $r->start_date->diffInDays($r->end_date) + 1
                : 1,
            'reason'            => $r->reason,
            'status'            => $r->status,
            'status_label'      => $this->statusLabel($r->status),
            'source'            => $r->source,
            'review_note'       => $r->review_note,
            'reviewed_at_label' => $r->reviewed_at?->locale('nl_BE')->isoFormat('D MMM YYYY HH:mm'),
            'conflicts'         => $conflicts,
            'conflict_count'    => count($conflicts),
        ];
    }

    private function periodLabel(LeaveRequest $r): string
    {
        if (! $r->start_date || ! $r->end_date) {
            return '';
        }

        if ($r->start_date->isSameDay($r->end_date)) {
            return ucfirst($r->start_date->locale('nl_BE')->isoFormat('ddd D MMM YYYY'));
        }

        $sameYear = $r->start_date->year === $r->end_date->year;

        return ucfirst($r->start_date->locale('nl_BE')->isoFormat($sameYear ? 'ddd D MMM' : 'ddd D MMM YYYY'))
            . ' – ' . ucfirst($r->end_date->locale('nl_BE')->isoFormat('ddd D MMM YYYY'));
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            LeaveRequest::STATUS_PENDING   => 'In afwachting',
            LeaveRequest::STATUS_APPROVED  => 'Goedgekeurd',
            LeaveRequest::STATUS_REJECTED  => 'Afgewezen',
            LeaveRequest::STATUS_CANCELLED => 'Ingetrokken',
            default                        => ucfirst($status),
        };
    }
}
