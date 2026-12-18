<?php

namespace App\Services;

use App\Domain\Display\OpeningHoursToday;
use App\Models\LeaveRequest;
use App\Models\OpeningException;
use App\Models\OpeningHour;
use App\Models\RegionSeason;
use App\Models\RosterAssignment;
use App\Models\RosterShift;
use App\Models\RosterSlot;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Beheert het slot-gebaseerde personeels-uurrooster.
 *
 *  1. Het ALGEMENE rooster (roster_slots) is de "vraag" per season_key x
 *     weekdag: tijd, rol, gewenst aantal, staand commentaar, met optionele
 *     standaard-invullers.
 *  2. Voor een CONCRETE week worden die slots uitgerold naar shiften
 *     (roster_shifts), waarbij per dag het actieve seizoen bepaald wordt uit
 *     RegionSeason (vakantie = eigen set slots). Mensen worden in de blokken
 *     toegewezen (roster_assignments).
 *
 * Genereren raakt enkel dagen aan die nog géén shift hebben → weekaanpassingen
 * blijven behouden. resetWeek() wist de week en rolt opnieuw uit.
 *
 * Bij genereren:
 *  - dagen waarop de zaak gesloten is (uitzondering "gesloten" of een gesloten
 *    weekdag volgens de openingsuren van dat seizoen) krijgen geen shiften;
 *  - standaard-invullers met goedgekeurd verlof op dat moment worden niet
 *    ingezet (de plek blijft open);
 *  - slots met relatieve tijden ('opening - 30 min', 'sluiting') krijgen de
 *    tijden volgens de openingsuren van die dag (uitzonderingen inbegrepen).
 */
class RosterService
{
    /** Maandag van de week waarin $date valt. */
    public function weekStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfWeek(CarbonImmutable::MONDAY);
    }

    /** Actieve medewerkers van een tenant. */
    public function staff(int $tenantId): Collection
    {
        return User::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    // ==================================================================
    //  Seizoen-resolutie (gelijk aan de openingsuren-conventie)
    // ==================================================================

    /**
     * De seizoenen van de regio, gesorteerd zoals de rest van de app:
     * hoogste priority eerst, dan vroegste date_from. De eerste die een datum
     * bevat wint. Geen match → 'regular'.
     */
    public function seasonsForRegion(?string $regionCode): Collection
    {
        if (!$regionCode) {
            return collect();
        }

        return RegionSeason::query()
            ->where('region_code', $regionCode)
            ->orderByDesc('priority')
            ->orderBy('date_from')
            ->get();
    }

    /** Resolveert één datum (Y-m-d) naar een season_key. */
    public function seasonKeyForDate(string $date, Collection $seasons): string
    {
        foreach ($seasons as $season) {
            $from  = $season->date_from?->toDateString();
            $until = $season->date_until?->toDateString();
            if ($from && $until && $date >= $from && $date <= $until) {
                return $season->season_key;
            }
        }

        return 'regular';
    }

    /** Map [datum => season_key] voor een lijst datums. */
    public function seasonMap(array $dates, ?string $regionCode): array
    {
        $seasons = $this->seasonsForRegion($regionCode);
        $out = [];
        foreach ($dates as $d) {
            $out[$d] = $this->seasonKeyForDate($d, $seasons);
        }

        return $out;
    }

    // ==================================================================
    //  Week ophalen / genereren / resetten
    // ==================================================================

    /** De 7 datums (Y-m-d) van de week. */
    public function weekDates(CarbonImmutable $weekStart): array
    {
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $weekStart->addDays($i)->toDateString();
        }

        return $dates;
    }

    /** Shiften van de week, met toewijzingen geladen. */
    public function weekShifts(int $tenantId, CarbonImmutable $weekStart): Collection
    {
        $dates = $this->weekDates($weekStart);

        return RosterShift::query()
            ->with('assignments')
            ->where('tenant_id', $tenantId)
            ->whereIn('date', $dates)
            ->orderBy('date')
            ->orderBy('starts_at')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Rolt slots uit naar shiften voor de week. Dagen die al een shift hebben
     * worden overgeslagen. Geeft het aantal aangemaakte shiften terug.
     */
    public function generateWeek(Tenant $tenant, CarbonImmutable $weekStart): int
    {
        return $this->generateWeekDetailed($tenant, $weekStart)['created'];
    }

    /**
     * Genereert $weeks weken vanaf $weekStart. Geeft opgetelde statistieken
     * terug (zie generateWeekDetailed) plus het aantal behandelde weken.
     */
    public function generateWeeks(Tenant $tenant, CarbonImmutable $weekStart, int $weeks): array
    {
        $total = ['created' => 0, 'closed_days' => [], 'skipped_defaults' => 0, 'weeks' => 0];

        for ($i = 0; $i < max(1, $weeks); $i++) {
            $res = $this->generateWeekDetailed($tenant, $weekStart->addWeeks($i));
            $total['created']          += $res['created'];
            $total['skipped_defaults'] += $res['skipped_defaults'];
            $total['closed_days']       = array_merge($total['closed_days'], $res['closed_days']);
            $total['weeks']++;
        }

        return $total;
    }

    /**
     * Zoals generateWeek, maar met details:
     *  - created          : aantal aangemaakte shiften
     *  - closed_days      : [['date' => Y-m-d, 'label' => ?string]] overgeslagen omdat gesloten
     *  - skipped_defaults : aantal standaard-invullers niet ingezet wegens verlof
     */
    public function generateWeekDetailed(Tenant $tenant, CarbonImmutable $weekStart): array
    {
        $dates    = $this->weekDates($weekStart);
        $seasonOf = $this->seasonMap($dates, $tenant->region_code);
        $closed   = $this->closedDates($tenant->id, $dates, $seasonOf);
        $opening  = $this->openingForDates($tenant, $dates);
        $leaves   = $this->approvedLeaves($tenant->id, $dates[0], $dates[6]);

        // Slots van deze tenant, geïndexeerd op season_key + weekdag.
        $slots = RosterSlot::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('sort_order')
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn ($s) => $s->season_key . '|' . $s->weekday);

        // Standaard-invullers per slot.
        $defaults = \App\Models\RosterSlotDefault::query()
            ->where('tenant_id', $tenant->id)
            ->get()
            ->groupBy('slot_id');

        // Dagen die al shiften hebben → niet aanraken.
        $existingDates = RosterShift::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('date', $dates)
            ->pluck('date')
            ->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())
            ->unique()
            ->flip();

        return DB::transaction(function () use ($dates, $seasonOf, $slots, $defaults, $existingDates, $tenant, $closed, $leaves, $opening) {
            $created = 0;
            $skipped = 0;
            $closedDays = [];

            foreach ($dates as $date) {
                if ($existingDates->has($date)) {
                    continue;
                }

                $weekday   = CarbonImmutable::parse($date)->dayOfWeekIso; // 1..7
                $seasonKey = $seasonOf[$date] ?? 'regular';
                $daySlots  = $slots->get($seasonKey . '|' . $weekday);

                if (!$daySlots) {
                    continue;
                }

                // Gesloten volgens een openingsuren-uitzondering → geen shiften.
                if (array_key_exists($date, $closed)) {
                    $closedDays[] = ['date' => $date, 'label' => $closed[$date]];
                    continue;
                }

                foreach ($daySlots as $slot) {
                    [$startsAt, $endsAt] = $slot->timesFor($opening[$date] ?? null);

                    $shift = RosterShift::query()->create([
                        'tenant_id'     => $tenant->id,
                        'date'          => $date,
                        'season_key'    => $seasonKey,
                        'slot_id'       => $slot->id,
                        'role_id'       => $slot->role_id,
                        'starts_at'     => $startsAt,
                        'ends_at'       => $endsAt,
                        'desired_count' => $slot->desired_count,
                        'comment'       => $slot->comment,
                        'note'          => null,
                        'status'        => 'scheduled',
                        'source'        => RosterShift::SOURCE_TEMPLATE,
                        'sort_order'    => $slot->sort_order,
                    ]);
                    $created++;

                    // Standaard-invullers automatisch toewijzen, tenzij met verlof.
                    foreach (($defaults->get($slot->id) ?? collect()) as $def) {
                        $onLeave = ($leaves->get($def->user_id) ?? collect())
                            ->contains(fn (LeaveRequest $l) => $l->coversShift($date, $startsAt, $endsAt));

                        if ($onLeave) {
                            $skipped++;
                            continue;
                        }

                        RosterAssignment::query()->create([
                            'tenant_id' => $tenant->id,
                            'shift_id'  => $shift->id,
                            'user_id'   => $def->user_id,
                            'source'    => RosterAssignment::SOURCE_TEMPLATE,
                        ]);
                    }
                }
            }

            return ['created' => $created, 'closed_days' => $closedDays, 'skipped_defaults' => $skipped];
        });
    }

    // ==================================================================
    //  Openingsuren & verlof
    // ==================================================================

    /**
     * [datum => label] van de datums waarop de zaak gesloten is:
     *  1. een uitzondering "gesloten" (feestdag, Kerstmis, ...), of
     *  2. de openingsuren van het seizoen (met terugval op 'regular') zetten die
     *     weekdag uitdrukkelijk op gesloten.
     * Een weekdag zonder ingestelde openingsuren telt niet als gesloten, zodat een
     * zaak zonder openingsuren gewoon kan blijven plannen.
     * Een uitzondering "open" wint altijd.
     */
    public function closedDates(int $tenantId, array $dates, array $seasonOf = []): array
    {
        $exceptions = OpeningException::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('date', $dates)
            ->get()
            ->keyBy(fn (OpeningException $e) => CarbonImmutable::parse($e->date)->toDateString());

        $hours = OpeningHour::query()
            ->where('tenant_id', $tenantId)
            ->get()
            ->groupBy('season_key');

        $closed = [];
        foreach ($dates as $date) {
            if ($ex = $exceptions->get($date)) {
                if (! $ex->is_open) {
                    $closed[$date] = $ex->label ?: null;
                }
                continue;
            }

            $weekday = CarbonImmutable::parse($date)->dayOfWeekIso;
            $season  = $seasonOf[$date] ?? 'regular';
            $row = ($hours->get($season) ?? collect())->firstWhere('weekday', $weekday)
                ?? ($hours->get('regular') ?? collect())->firstWhere('weekday', $weekday);

            if ($row && ! $row->is_open) {
                $closed[$date] = 'gesloten volgens openingsuren';
            }
        }

        return $closed;
    }

    /** Openingsuren per datum: [datum => ['is_open', 'from', 'until', 'label']]. */
    public function openingForDates(Tenant $tenant, array $dates): array
    {
        $resolver = new OpeningHoursToday($tenant);
        $out = [];
        foreach ($dates as $d) {
            $info = $resolver->forDate(CarbonImmutable::parse($d));
            $out[$d] = [
                'is_open' => (bool) $info['is_open'],
                'from'    => $info['from'],
                'until'   => $info['until'],
                'label'   => $info['label'],
            ];
        }

        return $out;
    }

    /**
     * Openingsuren per weekdag van een seizoen, met terugval op 'regular' zoals
     * OpeningHoursToday: [weekday => ['is_open', 'from', 'until']] (1..7).
     */
    public function openingForSeason(int $tenantId, string $seasonKey): array
    {
        $rows = OpeningHour::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('season_key', array_unique([$seasonKey, 'regular']))
            ->get()
            ->groupBy('season_key');

        $hm = fn ($t) => $t ? substr((string) $t, 0, 5) : null;

        $out = [];
        for ($wd = 1; $wd <= 7; $wd++) {
            $row = ($rows->get($seasonKey) ?? collect())->firstWhere('weekday', $wd)
                ?? ($rows->get('regular') ?? collect())->firstWhere('weekday', $wd);

            $from  = $row ? $hm($row->open_from) : null;
            $until = $row ? $hm($row->open_until) : null;
            $out[$wd] = [
                'is_open' => (bool) ($row?->is_open && $from && $until),
                'from'    => $from,
                'until'   => $until,
            ];
        }

        return $out;
    }

    /** Goedgekeurd verlof dat de periode raakt, gegroepeerd per user_id. */
    public function approvedLeaves(int $tenantId, string $from, string $until): Collection
    {
        return LeaveRequest::query()
            ->where('tenant_id', $tenantId)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereDate('start_date', '<=', $until)
            ->whereDate('end_date', '>=', $from)
            ->get()
            ->groupBy('user_id');
    }

    /** Ingeplande shiften van de medewerker die door dit verlof gedekt worden. */
    public function shiftsCoveredBy(LeaveRequest $leave): Collection
    {
        $start = $leave->start_date?->toDateString();
        $end   = $leave->end_date?->toDateString();
        if (! $start || ! $end) {
            return collect();
        }

        return RosterShift::query()
            ->with('role:id,name')
            ->where('tenant_id', $leave->tenant_id)
            ->whereBetween('date', [$start, $end])
            ->whereHas('assignments', fn ($q) => $q->where('user_id', $leave->user_id))
            ->orderBy('date')
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (RosterShift $s) => $leave->coversShift(
                $s->date->toDateString(), (string) $s->starts_at, (string) $s->ends_at
            ))
            ->values();
    }

    /** Haalt de medewerker uit alle shiften die het verlof dekt. Geeft het aantal terug. */
    public function removeAssignmentsCoveredBy(LeaveRequest $leave): int
    {
        $shiftIds = $this->shiftsCoveredBy($leave)->pluck('id');
        if ($shiftIds->isEmpty()) {
            return 0;
        }

        return RosterAssignment::query()
            ->whereIn('shift_id', $shiftIds)
            ->where('user_id', $leave->user_id)
            ->delete();
    }

    /** Wist de week (shiften + toewijzingen) en rolt opnieuw uit. */
    public function resetWeek(Tenant $tenant, CarbonImmutable $weekStart): int
    {
        $dates = $this->weekDates($weekStart);

        DB::transaction(function () use ($tenant, $dates) {
            $shiftIds = RosterShift::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('date', $dates)
                ->pluck('id');

            RosterAssignment::query()->whereIn('shift_id', $shiftIds)->delete();
            RosterShift::query()->whereIn('id', $shiftIds)->delete();
        });

        return $this->generateWeek($tenant, $weekStart);
    }
}
