<?php

namespace Tests\Feature;

use App\Domain\Display\OpeningHoursToday;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesOrderTables;
use Tests\TestCase;

/** Backoffice → Rapportering: drukte per uur. In de herfstvakantie van 2026 is het open van 10u30 tot 18u. */
class VisitsPerHourTest extends TestCase
{
    use CreatesOrderTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderTables();
        DB::statement('ALTER TABLE tenants ADD region_code varchar');
        DB::statement('ALTER TABLE registrations ADD event_time time');
        DB::statement('ALTER TABLE registrations ADD checked_in_at datetime');
        DB::statement('ALTER TABLE registrations ADD checked_out_at datetime');
        foreach (['2026_04_20_200001_create_region_seasons_table', '2026_04_20_200003_create_opening_hours_table', '2026_04_20_200004_create_opening_exceptions_table'] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }

        DB::table('tenants')->where('id', 1)->update(['region_code' => 'BE-VL']);
        DB::table('region_seasons')->insert(['region_code' => 'BE-VL', 'season_key' => 'school_vac', 'season_name' => 'Herfstvakantie', 'date_from' => '2026-11-02', 'date_until' => '2026-11-08', 'priority' => 20]);
        foreach (range(1, 7) as $weekday) {
            DB::table('opening_hours')->insert([
                ['tenant_id' => 1, 'season_key' => 'school_vac', 'weekday' => $weekday, 'is_open' => true, 'open_from' => '10:30', 'open_until' => '18:00'],
                ['tenant_id' => 1, 'season_key' => 'regular', 'weekday' => $weekday, 'is_open' => $weekday === 3, 'open_from' => '13:30', 'open_until' => '18:00'],
            ]);
        }
        Carbon::setTestNow('2026-12-27 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function report(string $start = '2026-11-01', string $end = '2026-11-30'): array
    {
        return $this->withSession(['backoffice_auth' => ['user_id' => 1, 'tenant_id' => 1]])
            ->getJson("/api/backoffice/analytics/visits-per-hour?start={$start}&end={$end}")
            ->assertOk()->json('data');
    }

    private function visit(string $in, ?string $out, int $people, array $attributes = []): int
    {
        return DB::table('registrations')->insertGetId($attributes + [
            'tenant_id' => 1, 'event_date' => substr($in, 0, 10), 'status' => 'paid', 'participants_children' => $people - 1, 'participants_adults' => 1,
            'checked_in_at' => "{$in}:00", 'checked_out_at' => $out ? "{$out}:00" : null,
        ]);
    }

    private function hours(array $group): array
    {
        return collect($group['hours'])->keyBy('hour')->all();
    }

    public function test_revenue_counts_at_the_hour_of_arrival_and_averages_over_open_days(): void
    {
        $morning = $this->visit('2026-11-02 10:20', '2026-11-02 13:10', 6);                     // tien minuten te vroeg
        $this->order('2026-11-02 13:10:00', 90, ['registration_id' => $morning]);
        $this->order('2026-11-02 13:15:00', 20, ['registration_id' => $morning, 'refund_amount' => 10]);
        $afternoon = $this->visit('2026-11-03 14:05', '2026-11-03 18:00', 30);                  // dag met een lege voormiddag
        $this->order('2026-11-03 18:10:00', 400, ['registration_id' => $afternoon]);
        $this->order('2026-11-03 18:20:00', 7);                                                 // losse verkoop net na sluiting
        $this->visit('2026-11-03 14:00', null, 9, ['status' => 'no_show']);
        $this->visit('2026-11-03 14:00', null, 9, ['tenant_id' => 2]);
        // 4 t.e.m. 8 november: niemand, dus gesloten.

        $data = $this->report();
        $holiday = $data['groups'][0];
        $hours = $this->hours($holiday);

        $this->assertSame(['holiday', 2], [$holiday['key'], $holiday['days']]);
        $this->assertSame(range(10, 17), array_keys($hours));
        $this->assertEquals([3, 0, 0, 0, 15], [$hours[10]['visitors'], $hours[11]['visitors'], $hours[12]['visitors'], $hours[13]['visitors'], $hours[14]['visitors']]);
        $this->assertEquals([3, 3, 3, 3, 15, 15], array_column(array_slice($holiday['hours'], 0, 6), 'present'));
        $this->assertEquals([50, 200, 3.5], [$hours[10]['revenue'], $hours[14]['revenue'], $hours[17]['revenue']]);
        $this->assertEquals(
            ['days' => 2, 'empty_days' => 1, 'visitors' => 3, 'afternoon_visitors' => 15, 'revenue_days' => 2, 'revenue' => 50, 'afternoon_revenue' => 203.5],
            $holiday['morning']
        );
        $this->assertSame(['Herfstvakantie 2026'], array_column($data['mornings'], 'label'));
        $this->assertEquals(['visitors' => 0, 'revenue' => 0], $data['outside']);
    }

    public function test_hours_the_venue_was_closed_do_not_lower_the_average(): void
    {
        $this->visit('2026-11-02 11:00', '2026-11-02 12:00', 4);
        $this->visit('2026-11-11 13:40', '2026-11-11 15:00', 10);                               // gewone woensdag, open vanaf 13u30
        $private = $this->visit('2026-11-12 10:00', '2026-11-12 12:00', 25);                    // privégroep op een gesloten donderdag
        $this->order('2026-11-12 12:00:00', 300, ['registration_id' => $private]);

        $data = $this->report();
        $all = $this->hours($data['groups'][2]);

        $this->assertSame([1, 1, 2], array_column($data['groups'], 'days'));
        $this->assertEquals([1, 4], [$all[11]['days'], $all[11]['visitors']]);
        $this->assertEquals([2, 5], [$all[13]['days'], $all[13]['visitors']]);
        $this->assertNull($data['groups'][1]['morning']);
        $this->assertEquals(['visitors' => 25, 'revenue' => 300], $data['outside']);
    }

    public function test_loyverse_days_count_for_visitors_but_not_for_revenue(): void
    {
        $this->visit('2026-11-02 11:00', '2026-11-02 12:00', 4);
        $this->order('2026-11-02 12:00:00', 500, ['source' => 'loyverse']);
        $test = $this->visit('2026-11-02 15:00', '2026-11-02 16:00', 1);
        $this->order('2026-11-02 16:00:00', 999, ['registration_id' => $test]);
        $visit = $this->visit('2026-11-03 11:00', '2026-11-03 12:00', 2);
        $this->order('2026-11-03 12:00:00', 40, ['registration_id' => $visit]);

        $data = $this->report();
        $morning = $data['groups'][0]['morning'];

        $this->assertSame('2026-11-03', $data['revenue_from']);
        $this->assertEquals([2, 3, 1, 40, 0], [$morning['days'], $morning['visitors'], $morning['revenue_days'], $morning['revenue'], $morning['afternoon_revenue']]);
        $this->assertNull($this->report('2026-11-02', '2026-11-02')['groups'][0]['morning']['revenue']);
    }

    public function test_older_holidays_come_from_the_fixed_calendar(): void
    {
        $this->visit('2025-07-02 11:00', null, 3);
        $this->visit('2025-07-02 11:00', null, 5, ['checked_in_at' => null, 'event_time' => '15:00:00']);
        DB::table('opening_hours')->insert(['tenant_id' => 1, 'season_key' => 'summer', 'weekday' => 3, 'is_open' => true, 'open_from' => '10:30', 'open_until' => '18:00']);

        $data = $this->report('2025-01-01', '2026-12-31');

        $this->assertSame(['Zomervakantie 2025'], array_column($data['mornings'], 'label'));
        $this->assertEquals([3, 5], [$data['mornings'][0]['visitors'], $data['mornings'][0]['afternoon_visitors']]);
    }

    public function test_today_and_the_future_do_not_count(): void
    {
        $this->visit('2026-12-27 10:45', null, 5);

        $this->assertSame([0, 0, 0], array_column($this->report('2026-12-27', '2026-12-31')['groups'], 'days'));
        $this->assertSame([], $this->report('2026-01-01', '2026-12-31')['mornings']);
    }

    public function test_opening_hours_for_a_range_follow_exceptions_and_seasons(): void
    {
        DB::table('opening_exceptions')->insert([
            ['tenant_id' => 1, 'date' => '2026-11-03', 'is_open' => false, 'open_from' => null, 'open_until' => null, 'label' => 'Dicht'],
            ['tenant_id' => 1, 'date' => '2026-11-12', 'is_open' => true, 'open_from' => '10:00', 'open_until' => '12:00', 'label' => null],
        ]);
        $hours = new OpeningHoursToday(Tenant::find(1));
        $days = $hours->forRange(CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-12'));

        $this->assertCount(11, $days);
        $this->assertSame(['date' => '2026-11-02', 'weekday' => 1, 'label' => null, 'is_open' => true, 'from' => '10:30', 'until' => '18:00'], $days['2026-11-02']);
        $this->assertSame(['date' => '2026-11-03', 'weekday' => 2, 'label' => 'Dicht', 'is_open' => false, 'from' => null, 'until' => null], $days['2026-11-03']);
        $this->assertSame([false, '13:30', '10:00'], [$days['2026-11-10']['is_open'], $days['2026-11-11']['from'], $days['2026-11-12']['from']]);
        $this->assertSame($days['2026-11-11'], $hours->forDate(CarbonImmutable::parse('2026-11-11')));
    }
}
