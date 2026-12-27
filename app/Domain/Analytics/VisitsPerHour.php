<?php

namespace App\Domain\Analytics;

use App\Domain\Display\OpeningHoursToday;
use App\Models\Order;
use App\Models\RegionSeason;
use App\Models\Registration;
use App\Models\Tenant;
use App\Support\SchoolHolidayCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bezoekers en omzet per uur van de dag, gemiddeld per dag die op dat uur open was.
 *
 * - Bezoekers tellen op het uur waarop ze incheckten (anders het gereserveerde uur).
 * - Klanten betalen bij het vertrek. Daarom telt de omzet van een reservatie op het uur waarop die
 *   groep toekwam; losse verkoop telt op het uur van betalen.
 * - Loyverse-bonnen hangen niet aan een reservatie, dus hun aankomstuur is onbekend. De omzet telt
 *   pas vanaf de dag na de laatste Loyverse-bon, met een eigen aantal dagen als noemer.
 * - Een dag zonder één bezoeker of bon telt als gesloten, ook als er openingsuren voor bestaan.
 */
final class VisitsPerHour
{
    /** Voor dit uur is het "voormiddag". */
    public const AFTERNOON_HOUR = 13;

    /** Wie net voor opening toekomt of net na sluiting betaalt, telt bij het eerste of laatste uur. */
    private const MARGIN_MINUTES = 60;

    public function __construct(private readonly Tenant $tenant)
    {
    }

    public function report(CarbonImmutable $start, CarbonImmutable $end): array
    {
        // Een dag die nog bezig is, heeft nog geen volledige namiddag.
        $end = $end->min(CarbonImmutable::yesterday());
        $holidays = $this->holidays($start, $end);
        $revenueFrom = $this->revenueFrom();
        $outside = ['visitors' => 0, 'revenue' => 0.0];

        $arrivals = $start->lte($end) ? $this->arrivals($start, $end) : collect();
        $days = $start->lte($end) ? $this->openDays($start, $end, $holidays, $revenueFrom, $arrivals->pluck('day')) : [];

        foreach ($arrivals as $row) {
            $revenue = $revenueFrom === null || $row->day >= $revenueFrom ? $row->revenue : 0.0;
            $hour = $this->hourOf($days[$row->day] ?? null, $row->minute);

            if ($hour === null) {
                $outside['visitors'] += $row->people;
                $outside['revenue'] += $revenue;
                continue;
            }

            $hours = &$days[$row->day]['hours'];
            $hours[$hour]['visitors'] += $row->people;
            $hours[$hour]['revenue'] += $revenue;

            foreach (array_keys($hours) as $open) {
                if ($open === $hour || ($open > $hour && $open * 60 < $row->left)) {
                    $hours[$open]['present'] += $row->people;
                }
            }
            unset($hours);
        }

        foreach ($days === [] ? [] : $this->looseSales($start, $end, $revenueFrom) as $row) {
            $hour = $this->hourOf($days[$row->day] ?? null, $row->minute);

            if ($hour === null) {
                $outside['revenue'] += $row->revenue;
            } else {
                $days[$row->day]['hours'][$hour]['revenue'] += $row->revenue;
            }
        }

        $inHoliday = array_filter($days, fn (array $day) => $day['holiday'] !== null);
        $other = array_diff_key($days, $inHoliday);

        return [
            'afternoon_hour' => self::AFTERNOON_HOUR,
            'revenue_from' => $revenueFrom,
            'groups' => [
                ['key' => 'holiday', 'label' => 'Schoolvakanties'] + $this->group($inHoliday),
                ['key' => 'other', 'label' => 'Buiten de vakanties'] + $this->group($other),
                ['key' => 'all', 'label' => 'Alle dagen'] + $this->group($days),
            ],
            'mornings' => $this->morningsPerHoliday($holidays, $days, $other),
            'outside' => ['visitors' => $outside['visitors'], 'revenue' => round($outside['revenue'], 2)],
        ];
    }

    /**
     * Schoolvakanties in de periode: de regiokalender (Admin → Regio's), aangevuld met de vaste
     * Vlaamse kalender voor de jaren die daar niet in staan.
     *
     * @return list<array{key: string, label: string, start: string, end: string}>
     */
    private function holidays(CarbonImmutable $start, CarbonImmutable $end): array
    {
        [$from, $until] = [$start->toDateString(), $end->toDateString()];
        $label = fn (string $name, string $date) => $name.' '.substr($date, 0, 4);

        $holidays = $this->tenant->region_code
            ? RegionSeason::query()
                ->where('region_code', $this->tenant->region_code)
                ->where('season_key', '!=', 'regular')
                ->whereDate('date_from', '<=', $until)
                ->whereDate('date_until', '>=', $from)
                ->orderByDesc('priority')
                ->get()
                ->map(fn (RegionSeason $season) => [
                    'key' => $season->season_key,
                    'label' => $label($season->season_name ?: $season->season_key, $season->date_from->toDateString()),
                    'start' => $season->date_from->toDateString(),
                    'end' => $season->date_until->toDateString(),
                ])
                ->all()
            : [];
        $known = $holidays;

        foreach (SchoolHolidayCalendar::all() as $year) {
            foreach ($year as $key => $holiday) {
                $overlaps = fn (array $other) => $other['start'] <= $holiday['end'] && $other['end'] >= $holiday['start'];

                if ($holiday['start'] <= $until && $holiday['end'] >= $from && ! collect($known)->contains($overlaps)) {
                    $holidays[] = [
                        'key' => $key === 'summer' ? 'summer' : 'school_vac',
                        'label' => $label($holiday['label'], $holiday['start']),
                        'start' => $holiday['start'],
                        'end' => $holiday['end'],
                    ];
                }
            }
        }

        return $holidays;
    }

    /** Eerste dag waarop omzet een aankomstuur heeft, of null als er nooit Loyverse-bonnen waren. */
    private function revenueFrom(): ?string
    {
        $last = $this->paidOrders()->where('source', 'loyverse')->max('paid_at');

        return $last ? CarbonImmutable::parse($last)->addDay()->toDateString() : null;
    }

    /**
     * Dagen met openingsuren waarop er ook echt iemand was.
     *
     * @return array<string, array{open: int, close: int, holiday: ?int, has_revenue: bool, hours: array<int, array{visitors: int, present: int, revenue: float}>}>
     */
    private function openDays(CarbonImmutable $start, CarbonImmutable $end, array $holidays, ?string $revenueFrom, Collection $arrivalDays): array
    {
        $active = $this->paidOrders()
            ->whereBetween('paid_at', [$start->startOfDay(), $end->endOfDay()])
            ->selectRaw('DATE(paid_at) as day')
            ->distinct()
            ->pluck('day')
            ->merge($arrivalDays)
            ->flip();

        $days = [];
        foreach ((new OpeningHoursToday($this->tenant))->forRange($start, $end, $holidays) as $date => $day) {
            if (! $day['is_open'] || ! $active->has($date)) {
                continue;
            }

            $open = self::minutes($day['from']);
            $close = self::minutes($day['until']);
            $close = $close <= $open ? 24 * 60 : $close;                                 // open tot middernacht
            $holiday = collect($holidays)->search(fn (array $holiday) => $holiday['start'] <= $date && $holiday['end'] >= $date);

            $days[$date] = [
                'open' => $open,
                'close' => $close,
                'holiday' => $holiday === false ? null : $holiday,
                'has_revenue' => $revenueFrom === null || $date >= $revenueFrom,
                'hours' => array_fill_keys(range(intdiv($open, 60), intdiv($close - 1, 60)), ['visitors' => 0, 'present' => 0, 'revenue' => 0.0]),
            ];
        }

        return $days;
    }

    /** Reservaties die effectief kwamen, met hun netto betaalde omzet. */
    private function arrivals(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $revenue = $this->paidOrders()
            ->whereNotNull('registration_id')
            ->groupBy('registration_id')
            ->selectRaw('registration_id, SUM('.Order::NET_REVENUE_SQL.') as revenue');

        return DB::table('registrations as r')
            ->leftJoinSub($revenue, 'o', 'o.registration_id', '=', 'r.id')
            ->where('r.tenant_id', $this->tenant->id)
            ->whereIn('r.status', [Registration::STATUS_CHECKED_IN, Registration::STATUS_CHECKED_OUT, Registration::STATUS_PAID])
            ->where(fn (Builder $query) => $query
                ->whereBetween('r.checked_in_at', [$start->startOfDay(), $end->endOfDay()])
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('r.checked_in_at')
                    ->whereNotNull('r.event_time')
                    ->whereDate('r.event_date', '>=', $start->toDateString())
                    ->whereDate('r.event_date', '<=', $end->toDateString())))
            ->selectRaw('r.checked_in_at, r.checked_out_at, r.event_date, r.event_time, o.revenue')
            ->selectRaw('COALESCE(r.participants_children,0) + COALESCE(r.participants_adults,0) + COALESCE(r.participants_supervisors,0) as people')
            ->get()
            ->map(function (object $row) {
                $in = $row->checked_in_at ?? substr($row->event_date, 0, 10).' '.$row->event_time;
                $out = $row->checked_out_at;

                return (object) [
                    'day' => substr($in, 0, 10),
                    'minute' => self::minutes(substr($in, 11)),
                    // Zonder vertrekuur telt de groep enkel als aanwezig in het uur van aankomst.
                    'left' => match (true) {
                        $out === null => 0,
                        substr($out, 0, 10) > substr($in, 0, 10) => 24 * 60,
                        default => self::minutes(substr($out, 11)),
                    },
                    'people' => (int) $row->people,
                    'revenue' => (float) $row->revenue,
                ];
            });
    }

    /** Betaalde bonnen zonder reservatie. */
    private function looseSales(CarbonImmutable $start, CarbonImmutable $end, ?string $revenueFrom): Collection
    {
        $from = $revenueFrom ? $start->max(CarbonImmutable::parse($revenueFrom)) : $start;

        return $this->paidOrders()
            ->whereNull('registration_id')
            ->whereBetween('paid_at', [$from->startOfDay(), $end->endOfDay()])
            ->selectRaw('paid_at, '.Order::NET_REVENUE_SQL.' as revenue')
            ->get()
            ->map(fn (object $row) => (object) [
                'day' => substr($row->paid_at, 0, 10),
                'minute' => self::minutes(substr($row->paid_at, 11)),
                'revenue' => (float) $row->revenue,
            ]);
    }

    private function paidOrders(): Builder
    {
        return DB::table('orders')
            ->where('tenant_id', $this->tenant->id)
            ->where('status', Order::STATUS_PAID)
            ->whereNull('cancelled_at');
    }

    /** Uur waarbij dit tijdstip telt, of null als de zaak toen niet open was. */
    private function hourOf(?array $day, int $minute): ?int
    {
        if ($day === null || $minute < $day['open'] - self::MARGIN_MINUTES || $minute >= $day['close'] + self::MARGIN_MINUTES) {
            return null;
        }

        return intdiv(max($day['open'], min($day['close'] - 1, $minute)), 60);
    }

    private function group(array $days): array
    {
        $hours = [];
        foreach ($days as $day) {
            foreach ($day['hours'] as $hour => $values) {
                $hours[$hour][] = $values + ['has_revenue' => $day['has_revenue']];
            }
        }
        ksort($hours);

        return [
            'days' => count($days),
            'hours' => array_map(function (int $hour) use ($hours) {
                $withRevenue = array_filter($hours[$hour], fn (array $values) => $values['has_revenue']);

                return [
                    'hour' => $hour,
                    'days' => count($hours[$hour]),
                    'visitors' => self::average(array_column($hours[$hour], 'visitors'), 1),
                    'present' => self::average(array_column($hours[$hour], 'present'), 1),
                    'revenue' => self::average(array_column($withRevenue, 'revenue'), 2),
                ];
            }, array_keys($hours)),
            'morning' => $this->morning($days),
        ];
    }

    /** Voor- en namiddag naast elkaar, enkel over de dagen die al in de voormiddag opengingen. */
    private function morning(array $days): ?array
    {
        $visitors = $revenue = ['morning' => [], 'afternoon' => []];

        foreach ($days as $day) {
            if ($day['open'] >= self::AFTERNOON_HOUR * 60) {
                continue;
            }

            $isMorning = fn (array $values, int $hour) => $hour < self::AFTERNOON_HOUR;
            $morning = array_filter($day['hours'], $isMorning, ARRAY_FILTER_USE_BOTH);
            $parts = ['morning' => $morning, 'afternoon' => array_diff_key($day['hours'], $morning)];

            foreach ($parts as $part => $hours) {
                $visitors[$part][] = array_sum(array_column($hours, 'visitors'));

                if ($day['has_revenue']) {
                    $revenue[$part][] = array_sum(array_column($hours, 'revenue'));
                }
            }
        }

        return $visitors['morning'] === [] ? null : [
            'days' => count($visitors['morning']),
            'empty_days' => count(array_filter($visitors['morning'], fn (int $people) => $people === 0)),
            'visitors' => self::average($visitors['morning'], 1),
            'afternoon_visitors' => self::average($visitors['afternoon'], 1),
            'revenue_days' => count($revenue['morning']),
            'revenue' => self::average($revenue['morning'], 2),
            'afternoon_revenue' => self::average($revenue['afternoon'], 2),
        ];
    }

    private function morningsPerHoliday(array $holidays, array $days, array $other): array
    {
        uasort($holidays, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        $rows = [];
        foreach ($holidays as $index => $holiday) {
            $rows[] = ['label' => $holiday['label'], 'morning' => $this->morning(array_filter($days, fn (array $day) => $day['holiday'] === $index))];
        }
        $rows[] = ['label' => 'Buiten de vakanties', 'morning' => $this->morning($other)];

        return collect($rows)
            ->filter(fn (array $row) => $row['morning'] !== null)
            ->map(fn (array $row) => ['label' => $row['label']] + $row['morning'])
            ->values()
            ->all();
    }

    /** @param list<int|float> $values */
    private static function average(array $values, int $decimals): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), $decimals);
    }

    /** "10:30" of "10:30:00" in minuten sinds middernacht. */
    private static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }
}
