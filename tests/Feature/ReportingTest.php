<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesOrderTables;
use Tests\TestCase;

/**
 * Backoffice → Rapportering: bedragen, vergelijking, filters en indeling per staaf.
 *   php artisan test --filter=ReportingTest
 */
class ReportingTest extends TestCase
{
    use CreatesOrderTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderTables();
        $this->addLoyverseColumns();
        Carbon::setTestNow('2026-12-27 21:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function report(array $params)
    {
        return $this->withSession(['backoffice_auth' => ['user_id' => 1, 'tenant_id' => 1]])
            ->getJson('/api/backoffice/analytics/reporting?' . http_build_query($params));
    }

    public function test_year_per_month_with_refunds_and_exclusions(): void
    {
        $this->order('2026-03-01 00:00:00', 100);
        $this->order('2026-03-31 23:59:59', 50, ['refund_amount' => 20]);
        $this->order('2026-03-15 12:00:00', -10, ['source' => 'loyverse']);
        $this->order('2025-03-10 12:00:00', 80, ['source' => 'loyverse']);
        $this->order('2025-12-28 12:00:00', 999);                                    // na de dag van vandaag, vorig jaar
        $this->order('2026-03-02 12:00:00', 999, ['tenant_id' => 2]);
        $this->order('2026-03-02 12:00:00', 999, ['status' => 'open']);
        $this->order('2026-03-02 12:00:00', 999, ['cancelled_at' => '2026-03-02 13:00:00']);

        $data = $this->report(['period' => 'year', 'year' => 2026])->assertOk()
            ->assertJsonPath('data.chart.granularity', 'month')
            ->assertJsonCount(12, 'data.chart.buckets')
            ->assertJsonPath('data.primary_period.is_cut', true)
            ->assertJsonPath('data.primary_period.end', '2026-12-27')
            ->assertJsonPath('data.comparison_period.end', '2025-12-27')
            ->json('data');

        $this->assertEquals(120, $data['summary']['primary']['revenue']);
        $this->assertEquals(80, $data['summary']['comparison']['revenue']);
        $this->assertEquals(['revenue' => 120, 'orders' => 3, 'avg_order_value' => 40, 'items' => 6], $data['chart']['buckets'][2]['primary']);
        $this->assertEquals(80, $data['chart']['buckets'][2]['comparison']['revenue']);
        $this->assertEquals($data['summary']['primary']['revenue'], collect($data['chart']['buckets'])->sum('primary.revenue'));
    }

    public function test_filters_apply_to_every_figure(): void
    {
        $this->order('2026-05-01 10:00:00', 100, ['source' => 'walk_in', 'payment_method' => 'cash']);
        $this->order('2026-05-01 11:00:00', 40, ['source' => 'loyverse', 'payment_method' => 'card']);

        $data = $this->report(['period' => 'month', 'year' => 2026, 'number' => 5, 'source' => 'loyverse', 'payment_method' => 'card', 'compare_mode' => 'none'])
            ->assertOk()->assertJsonPath('data.comparison_period', null)->assertJsonPath('data.summary.comparison', null)->json('data');

        $this->assertEquals(40, $data['summary']['primary']['revenue']);
        $this->assertEquals(['revenue' => 40, 'orders' => 1, 'avg_order_value' => 40, 'items' => 2], $data['chart']['buckets'][0]['primary']);
        $this->assertNull($data['chart']['buckets'][0]['comparison']);
        $this->assertEquals(40, $data['top_products'][0]['revenue']);
    }

    public function test_old_category_is_used_without_a_matching_product(): void
    {
        DB::table('product_categories')->insert(['id' => 1, 'tenant_id' => 1, 'name' => 'Drank']);
        DB::table('products')->insert(['id' => 1, 'tenant_id' => 1, 'product_category_id' => 1, 'name' => 'Cola']);
        $this->order('2026-05-01 10:00:00', 5, [], [['name' => 'Cola', 'product_id' => 1, 'legacy_category' => 'Snacks']]);
        $this->order('2026-05-01 10:00:00', 7, [], [['name' => 'Oud drankje', 'legacy_category' => 'Drank']]);
        $this->order('2026-05-01 10:00:00', 1, [], [['name' => 'Iets']]);

        $data = $this->report(['period' => 'month', 'year' => 2026, 'number' => 5])->assertOk()->json('data');

        $this->assertEquals([['Drank', 12], ['Onbekend', 1]], collect($data['category_breakdown'])->map(fn ($row) => [$row['label'], $row['revenue']])->all());
        $this->assertSame(['Drank', 'Drank', 'Onbekend'], array_column($data['top_products'], 'category'));
    }

    public function test_customer_sources_count_new_and_old_reservations(): void
    {
        $this->reservation('2026-01-10', ['facebook' => true, 'internet' => true, 'instagram' => true]);
        $this->reservation('2026-01-20', ['legacy_id' => 5, 'legacy_source' => 'facebook,friends']);
        $this->reservation('2026-03-01', ['already_visited' => '1', 'social_media' => 1, 'facade' => '0']);
        $this->reservation('2026-03-02', ['already_visited' => false, 'legacy_source' => null]);
        $this->reservation('2026-03-03', null);
        $this->reservation('2026-03-04', ['already_visited' => true]);                // vaste klant zonder kanaal
        $this->reservation('2026-03-03', ['facebook' => true], 2);                    // andere zaak
        $this->reservation('2025-02-01', ['legacy_source' => 'newspaper,front']);

        $data = $this->report(['period' => 'quarter', 'year' => 2026, 'number' => 1])->assertOk()->json('data.customer_sources');

        $this->assertSame(['total' => 6, 'answered' => 3, 'returning' => 2, 'social' => 3], array_slice($data['primary'], 0, 4));
        $this->assertSame(
            ['facebook' => 2, 'instagram' => 1, 'social_media' => 1, 'recommended_by_friend' => 1, 'internet' => 1, 'facade' => 0, 'newspaper' => 0],
            collect($data['rows'])->mapWithKeys(fn ($row) => [$row['key'] => $data['primary']['sources'][$row['key']]])->all()
        );
        $this->assertSame([1, 1, 1], [$data['comparison']['answered'], $data['comparison']['sources']['newspaper'], $data['comparison']['sources']['facade']]);
        $this->assertSame([['2026-01', 2], ['2026-02', 0], ['2026-03', 4]], array_map(fn ($month) => [$month['month'], $month['total']], $data['months']));
        $this->assertSame(2, $data['months'][0]['sources']['facebook']);

        $this->assertNull($this->report(['period' => 'month', 'year' => 2026, 'number' => 1, 'compare_mode' => 'none'])->json('data.customer_sources.comparison'));
    }

    public function test_revenue_per_customer_source_counts_every_reservation_once(): void
    {
        $facebook = $this->reservation('2026-07-04', ['facebook' => true], 1, 'An@Example.be');
        $mixed = $this->reservation('2026-07-05', ['social_media' => true, 'internet' => true]);
        $internet = $this->reservation('2026-07-06', ['internet' => true]);
        $returning = $this->reservation('2026-07-07', ['already_visited' => true], 1, 'an@example.be ');     // zelfde klant, later
        $this->reservation('2026-07-08', ['instagram' => true]);                                              // geen bon
        $unknown = $this->reservation('2026-07-09', null);
        $autumn = $this->reservation('2026-10-01', null, 1, 'an@example.be');                                 // buiten de periode
        $before = $this->reservation('2026-06-01', null, 1, 'an@example.be');                                 // vóór de eerste keer

        $this->order('2026-07-04 18:00:00', 100, ['registration_id' => $facebook]);
        $this->order('2026-07-04 19:00:00', 30, ['registration_id' => $facebook, 'refund_amount' => 10]);
        $this->order('2026-07-04 19:00:00', 500, ['registration_id' => $facebook, 'status' => 'open']);
        $this->order('2026-07-04 19:00:00', 500, ['registration_id' => $facebook, 'cancelled_at' => '2026-07-04 20:00:00']);
        $this->order('2026-07-05 18:00:00', 200, ['registration_id' => $mixed]);
        $this->order('2026-07-06 18:00:00', 50, ['registration_id' => $internet]);
        $this->order('2026-07-07 18:00:00', 40, ['registration_id' => $returning]);
        $this->order('2026-07-09 18:00:00', 10, ['registration_id' => $unknown]);
        $this->order('2026-10-01 18:00:00', 70, ['registration_id' => $autumn]);
        $this->order('2026-06-01 18:00:00', 999, ['registration_id' => $before]);
        $this->order('2026-07-10 18:00:00', 999);                                                             // losse verkoop

        // De bronfilter gaat over losse verkoop en reservaties en mag dit niet beïnvloeden.
        $data = $this->report(['period' => 'month', 'year' => 2026, 'number' => 7, 'source' => 'loyverse'])->assertOk()->json('data.customer_source_revenue');

        $this->assertEquals(['reservations' => 6, 'paid' => 5, 'revenue' => 420, 'average' => 84, 'median' => 50], $data['total']);
        $this->assertEquals(['reservations' => 3, 'paid' => 2, 'revenue' => 320, 'average' => 160, 'median' => 160], $data['social']);
        $this->assertEquals(['2026-07' => 320], $data['social_by_month']);
        $this->assertEquals(
            ['social_only' => 120, 'social_mixed' => 200, 'other' => 50, 'returning_only' => 40, 'unknown' => 10],
            array_column($data['groups'], 'revenue', 'key')
        );
        $this->assertEquals(['internet' => 250, 'social_media' => 200, 'facebook' => 120, 'instagram' => 0], array_column($data['channels'], 'revenue', 'key'));
        $this->assertEquals(['customers_with_email' => 1, 'paid' => 2, 'revenue' => 110], $data['social_later_visits']);
    }

    private function reservation(string $date, ?array $stats, int $tenantId = 1, ?string $email = null): int
    {
        return DB::table('registrations')->insertGetId([
            'email' => $email, 'tenant_id' => $tenantId, 'event_date' => $date, 'status' => 'paid', 'stats' => $stats === null ? null : json_encode($stats),
        ]);
    }

    public function test_invalid_input_is_refused(): void
    {
        $this->report(['period' => 'quarter', 'year' => 2026, 'number' => 5])->assertStatus(422);
        $this->report(['period' => 'holiday', 'holiday_key' => 'easter', 'holiday_year' => 2022])->assertStatus(422);
        $this->report(['period' => 'range', 'start_date' => '1990-01-01', 'end_date' => '2026-01-01'])->assertStatus(422);
        $this->report(['compare_mode' => 'onzin'])->assertStatus(422);
        $this->getJson('/api/backoffice/analytics/reporting')->assertOk();
    }

    public function test_dashboard_still_works(): void
    {
        // Extra tabellen die enkel het dashboard gebruikt.
        Schema::table('registrations', function (Blueprint $table) {
            $table->time('event_time')->nullable();
            $table->unsignedBigInteger('stay_option_id')->nullable();
        });
        Schema::create('staff_checkins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('checked_in_at');
            $table->timestamp('checked_out_at')->nullable();
        });
        $this->order('2026-12-26 10:00:00', 100, ['refund_amount' => 25], [['name' => 'Oud drankje', 'legacy_category' => 'Drank']]);

        $data = $this->withSession(['backoffice_auth' => ['user_id' => 1, 'tenant_id' => 1]])
            ->getJson('/api/backoffice/analytics/dashboard?period=custom&start_date=2026-01-01&end_date=2026-12-27')
            ->assertOk()->json('data');

        $this->assertEquals(75, $data['kpis']['revenue']['value']);
        $this->assertEquals(75, $data['trend']['total']);
        $this->assertSame('Drank', $data['category_breakdown'][0]['label']);
    }
}
