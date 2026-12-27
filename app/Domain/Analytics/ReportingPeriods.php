<?php

namespace App\Domain\Analytics;

use App\Support\SchoolHolidayCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Gekozen periode + vergelijkingsperiode van Backoffice → Rapportering, en de indeling van de grafiek.
 *
 * - Loopt de gekozen periode nog, dan stoppen beide periodes op dezelfde dag.
 * - "Vorige periode" van een maand/kwartaal/jaar is de vorige kalendermaand/-kwartaal/-jaar;
 *   van een vrije periode: evenveel dagen er vlak voor.
 * - Weken zijn blokken van 7 dagen vanaf de eerste dag van de periode. Zo telt elke staaf (behalve
 *   een onvolledige laatste) precies één weekend, ook in de vergelijkingsperiode.
 */
class ReportingPeriods
{
    public const TYPES = ['year', 'quarter', 'month', 'range', 'holiday'];

    public const COMPARE_LAST_YEAR = 'same_period_last_year';
    public const COMPARE_PREVIOUS = 'previous_period';
    public const COMPARE_NONE = 'none';
    public const COMPARE_CUSTOM = 'custom';
    public const COMPARE_MODES = [self::COMPARE_LAST_YEAR, self::COMPARE_PREVIOUS, self::COMPARE_NONE, self::COMPARE_CUSTOM];

    private const MAX_DAYS = 3660;

    private function __construct(
        public readonly string $type,
        public readonly string $compareMode,
        /** Volledige gekozen periode, ook het deel dat nog moet komen. */
        public readonly CarbonImmutable $fullStart,
        public readonly CarbonImmutable $fullEnd,
        /** Laatste dag die meetelt (vandaag als de periode nog loopt). */
        public readonly CarbonImmutable $end,
        public readonly ?CarbonImmutable $compareStart,
        public readonly ?CarbonImmutable $compareEnd,
        public readonly ?string $label = null,
        public readonly ?string $compareLabel = null,
    ) {
    }

    public static function fromInput(array $input, CarbonInterface $today): self
    {
        $today = self::day($today->format('Y-m-d'));
        $type = $input['period'] ?? (! empty($input['holiday_key']) ? 'holiday' : 'range');
        $compareMode = $input['compare_mode'] ?? self::COMPARE_LAST_YEAR;

        $label = null;
        $compareLabel = null;
        $holidayCompare = null;

        if ($type === 'holiday') {
            $key = (string) ($input['holiday_key'] ?? '');
            $holiday = SchoolHolidayCalendar::find($key, (int) ($input['holiday_year'] ?? $today->year));

            if (! $holiday) {
                throw ValidationException::withMessages(['holiday_key' => 'Voor deze schoolvakantie zijn geen datums bekend.']);
            }

            $holidayCompare = SchoolHolidayCalendar::find($key, (int) ($input['holiday_compare_year'] ?? $holiday['year'] - 1));
            $label = $holiday['label'];
            $compareLabel = $holidayCompare['label'] ?? null;
            $start = self::day($holiday['start']);
            $fullEnd = self::day($holiday['end']);
        } else {
            [$start, $fullEnd] = self::calendarPeriod($type, $input, $today);
        }

        $isRunning = $start->lte($today) && $fullEnd->gt($today);
        $end = $isRunning ? $today : $fullEnd;

        $compare = $type === 'holiday'
            ? ($holidayCompare ? self::cutToLength(self::day($holidayCompare['start']), self::day($holidayCompare['end']), $start, $end, $isRunning) : null)
            : self::comparison($type, $compareMode, $input, $start, $end, $isRunning);

        return new self($type, $compareMode, $start, $fullEnd, $end, $compare[0] ?? null, $compare[1] ?? null, $label, $compareLabel);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function calendarPeriod(string $type, array $input, CarbonImmutable $today): array
    {
        $year = (int) ($input['year'] ?? $today->year);
        $number = isset($input['number']) ? (int) $input['number'] : null;

        if ($type === 'year') {
            return [self::day("{$year}-01-01"), self::day("{$year}-12-31")];
        }

        if ($type === 'quarter' || $type === 'month') {
            $max = $type === 'quarter' ? 4 : 12;
            $number ??= $type === 'quarter' ? $today->quarter : $today->month;

            if ($number < 1 || $number > $max) {
                throw ValidationException::withMessages(['number' => 'Kies een geldige maand of een geldig kwartaal.']);
            }

            $months = $type === 'quarter' ? 3 : 1;
            $start = self::day(sprintf('%04d-%02d-01', $year, ($number - 1) * $months + 1));

            return [$start, self::lastDayOfMonths($start, $months)];
        }

        $start = isset($input['start_date']) ? self::day($input['start_date']) : $today->startOfMonth();
        $end = isset($input['end_date']) ? self::day($input['end_date']) : $today;

        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        self::guardLength('end_date', $start, $end);

        return [$start, $end];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private static function comparison(string $type, string $mode, array $input, CarbonImmutable $start, CarbonImmutable $end, bool $isRunning): ?array
    {
        if ($mode === self::COMPARE_CUSTOM) {
            if (empty($input['compare_start_date']) || empty($input['compare_end_date'])) {
                return null;
            }

            $from = self::day($input['compare_start_date']);
            $to = self::day($input['compare_end_date']);

            if ($to->lt($from)) {
                [$from, $to] = [$to, $from];
            }

            self::guardLength('compare_end_date', $from, $to);

            return self::cutToLength($from, $to, $start, $end, $isRunning);
        }

        if ($mode === self::COMPARE_NONE) {
            return null;
        }

        if ($type === 'range' && $mode === self::COMPARE_PREVIOUS) {
            return [$start->subDays(self::dayCount($start, $end)), $start->subDay()];
        }

        $months = match (true) {
            $mode === self::COMPARE_LAST_YEAR, $type === 'year' => 12,
            $type === 'quarter' => 3,
            default => 1,
        };
        $from = $start->subMonthsNoOverflow($months);

        // Volledige kalenderperiode: ook de vergelijking loopt tot haar eigen laatste dag (bv. 29 februari).
        if (! $isRunning && $type !== 'range') {
            return [$from, self::lastDayOfMonths($from, ['year' => 12, 'quarter' => 3, 'month' => 1][$type])];
        }

        return [$from, $end->subMonthsNoOverflow($months)];
    }

    /** Loopt de gekozen periode nog, dan telt de vergelijking evenveel dagen vanaf haar eigen begin. */
    private static function cutToLength(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $start, CarbonImmutable $end, bool $isRunning): array
    {
        return [$from, $isRunning ? $to->min($from->addDays(self::dayCount($start, $end) - 1)) : $to];
    }

    private static function guardLength(string $field, CarbonImmutable $from, CarbonImmutable $to): void
    {
        if (self::dayCount($from, $to) > self::MAX_DAYS) {
            throw ValidationException::withMessages([$field => 'Kies een periode van hoogstens 10 jaar.']);
        }
    }

    private static function lastDayOfMonths(CarbonImmutable $firstDay, int $months): CarbonImmutable
    {
        return $firstDay->addMonthsNoOverflow($months)->subDay();
    }

    /** Dagen los van zomer-/wintertijd, zodat verschillen altijd hele dagen zijn. */
    private static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
    }

    /** Aantal dagen, eerste en laatste dag inbegrepen. */
    public static function dayCount(CarbonInterface $start, CarbonInterface $end): int
    {
        return self::offset(self::day($start->format('Y-m-d')), self::day($end->format('Y-m-d'))) + 1;
    }

    private static function offset(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) round($from->diffInDays($to));
    }

    public function isCut(): bool
    {
        return $this->end->lt($this->fullEnd);
    }

    public function hasComparison(): bool
    {
        return $this->compareStart !== null;
    }

    public function granularity(): string
    {
        if (in_array($this->type, ['year', 'quarter', 'month'], true)) {
            return ['year' => 'month', 'quarter' => 'week', 'month' => 'day'][$this->type];
        }

        $days = self::dayCount($this->fullStart, $this->fullEnd);

        return $days <= 45 ? 'day' : ($days <= 200 ? 'week' : 'month');
    }

    public function primaryToArray(): array
    {
        return $this->describe($this->fullStart, $this->end, $this->label) + [
            'type' => $this->type,
            'full_end' => $this->fullEnd->toDateString(),
            'is_cut' => $this->isCut(),
        ];
    }

    public function comparisonToArray(): ?array
    {
        return $this->hasComparison()
            ? $this->describe($this->compareStart, $this->compareEnd, $this->compareLabel)
            : null;
    }

    private function describe(CarbonImmutable $start, CarbonImmutable $end, ?string $name): array
    {
        return [
            'name' => $name,
            'label' => sprintf('%s t.e.m. %s', $start->format('d/m/Y'), $end->format('d/m/Y')),
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'days' => self::dayCount($start, $end),
        ];
    }

    /**
     * Dagtotalen in staven gieten. Elke dag komt in precies één staaf, dus de som van de staven
     * is altijd het periodetotaal.
     *
     * @param array<string, array{revenue: float, orders: int, items: float}> $primary    per datum
     * @param array<string, array{revenue: float, orders: int, items: float}> $comparison per datum
     */
    public function buckets(array $primary, array $comparison = []): array
    {
        $buckets = [];

        for ($day = $this->fullStart; $day->lte($this->fullEnd); $day = $day->addDay()) {
            $this->addDay($buckets, $this->bucketIndex($day), 'primary', $day, $primary, $day->lte($this->end));
        }

        if ($this->hasComparison()) {
            for ($day = $this->compareStart; $day->lte($this->compareEnd); $day = $day->addDay()) {
                $this->addDay($buckets, $this->bucketIndex($this->mapToPrimary($day)), 'comparison', $day, $comparison, true);
            }
        }

        ksort($buckets);

        return array_map(function (array $bucket) {
            foreach (['primary', 'comparison'] as $side) {
                if ($bucket[$side] !== null) {
                    $bucket[$side] = $this->finish($bucket[$side]);
                }
            }

            return $bucket;
        }, array_values($buckets));
    }

    private function addDay(array &$buckets, int $index, string $side, CarbonImmutable $day, array $totals, bool $counts): void
    {
        $date = $day->toDateString();
        $prefix = $side === 'primary' ? '' : 'compare_';

        $buckets[$index] ??= [
            'from' => null, 'to' => null, 'compare_from' => null, 'compare_to' => null,
            'primary' => null, 'comparison' => null,
        ];
        $buckets[$index][$prefix . 'from'] ??= $date;

        // Dag die nog moet komen: de staaf krijgt een plaats op de as, maar geen waarde.
        if (! $counts) {
            if ($buckets[$index][$side] === null) {
                $buckets[$index][$prefix . 'to'] = $date;
            }

            return;
        }

        $buckets[$index][$prefix . 'to'] = $date;
        $buckets[$index][$side] ??= ['revenue' => 0.0, 'orders' => 0, 'items' => 0.0];

        foreach (['revenue', 'orders', 'items'] as $key) {
            $buckets[$index][$side][$key] += $totals[$date][$key] ?? 0;
        }
    }

    private function finish(array $totals): array
    {
        return [
            'revenue' => round($totals['revenue'], 2),
            'orders' => (int) $totals['orders'],
            'avg_order_value' => $totals['orders'] > 0 ? round($totals['revenue'] / $totals['orders'], 2) : 0.0,
            'items' => round($totals['items'], 2),
        ];
    }

    private function bucketIndex(CarbonImmutable $day): int
    {
        return match ($this->granularity()) {
            'month' => ($day->year - $this->fullStart->year) * 12 + $day->month - $this->fullStart->month,
            'week' => intdiv(self::offset($this->fullStart, $day), 7),
            default => self::offset($this->fullStart, $day),
        };
    }

    /** De dag in de gekozen periode die bij deze vergelijkingsdag hoort. */
    private function mapToPrimary(CarbonImmutable $day): CarbonImmutable
    {
        $sameDate = $this->type === 'year'
            ? in_array($this->compareMode, [self::COMPARE_LAST_YEAR, self::COMPARE_PREVIOUS], true)
            : $this->compareMode === self::COMPARE_LAST_YEAR && in_array($this->type, ['quarter', 'range'], true);

        return $sameDate
            ? $day->addYearNoOverflow()
            : $this->fullStart->addDays(self::offset($this->compareStart, $day));
    }
}
