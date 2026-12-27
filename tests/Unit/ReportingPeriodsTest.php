<?php

namespace Tests\Unit;

use App\Domain\Analytics\ReportingPeriods;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Periodes, vergelijking en indeling van de grafiek (geen database).
 *   php artisan test --filter=ReportingPeriodsTest
 */
class ReportingPeriodsTest extends TestCase
{
    private function periods(array $input, string $today = '2026-12-27'): ReportingPeriods
    {
        return ReportingPeriods::fromInput($input, CarbonImmutable::parse("{$today} 21:00", 'Europe/Brussels'));
    }

    public static function cases(): array
    {
        $last = 'same_period_last_year';
        $prev = 'previous_period';
        $range = fn (string $a, string $b, string $mode) => ['period' => 'range', 'start_date' => $a, 'end_date' => $b, 'compare_mode' => $mode];
        $year = fn (int $y, string $mode) => ['period' => 'year', 'year' => $y, 'compare_mode' => $mode];
        $quarter = fn (int $y, int $n, string $mode) => ['period' => 'quarter', 'year' => $y, 'number' => $n, 'compare_mode' => $mode];
        $month = fn (int $y, int $n, string $mode) => ['period' => 'month', 'year' => $y, 'number' => $n, 'compare_mode' => $mode];

        return [
            // [invoer, vandaag, begin, einde, vergelijk begin, vergelijk einde]
            'volledig jaar' => [$year(2025, $last), '2026-12-27', '2025-01-01', '2025-12-31', '2024-01-01', '2024-12-31'],
            'volledig jaar, vorige periode (was een dag te veel)' => [$year(2026, $prev), '2027-01-02', '2026-01-01', '2026-12-31', '2025-01-01', '2025-12-31'],
            'lopend jaar stopt op dezelfde dag' => [$year(2026, $last), '2026-12-27', '2026-01-01', '2026-12-27', '2025-01-01', '2025-12-27'],
            'lopend jaar op 29 februari' => [$year(2028, $last), '2028-02-29', '2028-01-01', '2028-02-29', '2027-01-01', '2027-02-28'],
            'kwartaal, vorig kwartaal' => [$quarter(2026, 1, $prev), '2026-12-27', '2026-01-01', '2026-03-31', '2025-10-01', '2025-12-31'],
            'lopend kwartaal, vorig kwartaal' => [$quarter(2026, 4, $prev), '2026-12-27', '2026-10-01', '2026-12-27', '2026-07-01', '2026-09-27'],
            'lopend kwartaal op 31 mei' => [$quarter(2026, 2, $prev), '2026-05-31', '2026-04-01', '2026-05-31', '2026-01-01', '2026-02-28'],
            'maand, vorige maand' => [$month(2026, 5, $prev), '2026-12-27', '2026-05-01', '2026-05-31', '2026-04-01', '2026-04-30'],
            'januari, vorige maand' => [$month(2026, 1, $prev), '2026-12-27', '2026-01-01', '2026-01-31', '2025-12-01', '2025-12-31'],
            'maart, vorige maand' => [$month(2026, 3, $prev), '2026-12-27', '2026-03-01', '2026-03-31', '2026-02-01', '2026-02-28'],
            'februari t.o.v. schrikkeljaar' => [$month(2025, 2, $last), '2026-12-27', '2025-02-01', '2025-02-28', '2024-02-01', '2024-02-29'],
            'schrikkelfebruari t.o.v. gewoon jaar' => [$month(2024, 2, $last), '2026-12-27', '2024-02-01', '2024-02-29', '2023-02-01', '2023-02-28'],
            'lopende maand op de 31e' => [$month(2026, 3, $prev), '2026-03-30', '2026-03-01', '2026-03-30', '2026-02-01', '2026-02-28'],
            'laatste dag van de maand is volledig' => [$month(2026, 3, $prev), '2026-03-31', '2026-03-01', '2026-03-31', '2026-02-01', '2026-02-28'],
            'vrije periode, evenveel dagen ervoor' => [$range('2026-05-01', '2026-05-31', $prev), '2026-12-27', '2026-05-01', '2026-05-31', '2026-03-31', '2026-04-30'],
            'een dag' => [$range('2026-05-05', '2026-05-05', $prev), '2026-12-27', '2026-05-05', '2026-05-05', '2026-05-04', '2026-05-04'],
            'vrije periode over de zomertijd' => [$range('2026-03-28', '2026-03-30', $prev), '2026-12-27', '2026-03-28', '2026-03-30', '2026-03-25', '2026-03-27'],
            'vrije periode, vorig jaar' => [$range('2026-02-10', '2026-03-10', $last), '2026-12-27', '2026-02-10', '2026-03-10', '2025-02-10', '2025-03-10'],
            'lopende vrije periode' => [$range('2026-12-20', '2027-01-10', $prev), '2026-12-27', '2026-12-20', '2026-12-27', '2026-12-12', '2026-12-19'],
            'omgekeerde datums' => [$range('2026-05-31', '2026-05-01', $prev), '2026-12-27', '2026-05-01', '2026-05-31', '2026-03-31', '2026-04-30'],
            'vrije vergelijking' => [['period' => 'month', 'year' => 2026, 'number' => 5, 'compare_mode' => 'custom', 'compare_start_date' => '2024-05-01', 'compare_end_date' => '2024-05-20'], '2026-12-27', '2026-05-01', '2026-05-31', '2024-05-01', '2024-05-20'],
            'vakantie' => [['period' => 'holiday', 'holiday_key' => 'easter', 'holiday_year' => 2026, 'holiday_compare_year' => 2025], '2026-12-27', '2026-04-06', '2026-04-19', '2025-04-07', '2025-04-21'],
            'lopende vakantie: evenveel dagen' => [['period' => 'holiday', 'holiday_key' => 'christmas', 'holiday_year' => 2026, 'holiday_compare_year' => 2025], '2026-12-27', '2026-12-21', '2026-12-27', '2025-12-22', '2025-12-28'],
        ];
    }

    #[DataProvider('cases')]
    public function test_periods(array $input, string $today, string $start, string $end, string $compareStart, string $compareEnd): void
    {
        $periods = $this->periods($input, $today);

        $this->assertSame([$start, $end], [$periods->primaryToArray()['start'], $periods->primaryToArray()['end']]);
        $this->assertSame([$compareStart, $compareEnd], [$periods->comparisonToArray()['start'], $periods->comparisonToArray()['end']]);
    }

    public function test_day_counts_are_whole_numbers(): void
    {
        $periods = $this->periods(['period' => 'year', 'year' => 2025, 'compare_mode' => 'same_period_last_year']);

        $this->assertSame(365, $periods->primaryToArray()['days']);
        $this->assertSame(366, $periods->comparisonToArray()['days']);
        $this->assertFalse($periods->primaryToArray()['is_cut']);
    }

    public function test_no_comparison(): void
    {
        $this->assertNull($this->periods(['period' => 'year', 'year' => 2025, 'compare_mode' => 'none'])->comparisonToArray());
        // Vrije vergelijking zonder datums, of een vakantie zonder gegevens in het andere jaar.
        $this->assertNull($this->periods(['period' => 'year', 'year' => 2025, 'compare_mode' => 'custom'])->comparisonToArray());
        $this->assertNull($this->periods(['period' => 'holiday', 'holiday_key' => 'easter', 'holiday_year' => 2023, 'holiday_compare_year' => 2022])->comparisonToArray());
    }

    public function test_granularity(): void
    {
        $range = fn (string $end) => $this->periods(['period' => 'range', 'start_date' => '2025-01-01', 'end_date' => $end])->granularity();

        $this->assertSame('month', $this->periods(['period' => 'year', 'year' => 2025])->granularity());
        $this->assertSame('week', $this->periods(['period' => 'quarter', 'year' => 2025, 'number' => 2])->granularity());
        $this->assertSame('day', $this->periods(['period' => 'month', 'year' => 2025, 'number' => 2])->granularity());
        $this->assertSame('day', $range('2025-02-14'));   // 45 dagen
        $this->assertSame('week', $range('2025-02-15'));  // 46
        $this->assertSame('week', $range('2025-07-19'));  // 200
        $this->assertSame('month', $range('2025-07-20')); // 201
    }

    /** Elke dag telt één keer mee, wat de indeling ook is. */
    #[DataProvider('cases')]
    public function test_buckets_add_up_to_the_period(array $input, string $today, string $start, string $end, string $compareStart, string $compareEnd): void
    {
        $periods = $this->periods($input, $today);
        $perDay = fn (string $from, string $to) => collect(CarbonImmutable::parse($from)->toPeriod($to))
            ->mapWithKeys(fn ($day) => [$day->toDateString() => ['revenue' => 10.0, 'orders' => 1, 'items' => 2]])->all();

        $buckets = collect($periods->buckets($perDay($start, $end), $perDay($compareStart, $compareEnd)));

        $this->assertSame($periods->primaryToArray()['days'], $buckets->sum('primary.orders'));
        $this->assertSame($periods->comparisonToArray()['days'], $buckets->sum('comparison.orders'));
        $this->assertSame($start, $buckets->first()['from']);
        $this->assertSame($compareStart, $buckets->first()['compare_from']);
    }

    public function test_running_year_shows_twelve_months_and_leaves_the_future_empty(): void
    {
        $periods = $this->periods(['period' => 'year', 'year' => 2026], '2026-10-15');
        $buckets = $periods->buckets(['2026-10-15' => ['revenue' => 100.0, 'orders' => 4, 'items' => 6]], ['2025-10-15' => ['revenue' => 50.0, 'orders' => 1, 'items' => 1]]);

        $this->assertCount(12, $buckets);
        $this->assertSame(['2026-10-01', '2026-10-15', '2025-10-01', '2025-10-15'], [$buckets[9]['from'], $buckets[9]['to'], $buckets[9]['compare_from'], $buckets[9]['compare_to']]);
        $this->assertSame(['revenue' => 100.0, 'orders' => 4, 'avg_order_value' => 25.0, 'items' => 6.0], $buckets[9]['primary']);
        $this->assertSame(['2026-11-01', '2026-11-30', null, null], [$buckets[10]['from'], $buckets[10]['to'], $buckets[10]['primary'], $buckets[10]['comparison']]);
    }

    public function test_longer_comparison_month_gets_its_own_bars(): void
    {
        $periods = $this->periods(['period' => 'month', 'year' => 2026, 'number' => 2, 'compare_mode' => 'previous_period']);
        $buckets = $periods->buckets([], ['2026-01-31' => ['revenue' => 70.0, 'orders' => 1, 'items' => 1]]);

        $this->assertCount(31, $buckets);
        $this->assertNull($buckets[30]['from']);
        $this->assertNull($buckets[30]['primary']);
        $this->assertSame('2026-01-31', $buckets[30]['compare_from']);
        $this->assertSame(70.0, $buckets[30]['comparison']['revenue']);
    }

    public function test_quarter_weeks_are_blocks_of_seven_days(): void
    {
        $buckets = $this->periods(['period' => 'quarter', 'year' => 2026, 'number' => 1])->buckets([], []);

        $this->assertCount(13, $buckets);
        $this->assertSame(['2026-01-08', '2026-01-14', '2025-01-08', '2025-01-14'], [$buckets[1]['from'], $buckets[1]['to'], $buckets[1]['compare_from'], $buckets[1]['compare_to']]);
    }
}
