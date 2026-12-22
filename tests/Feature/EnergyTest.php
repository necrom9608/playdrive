<?php

namespace Tests\Feature;

use App\Models\EnergyMeter;
use App\Models\EnergyReading;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Energiemeter (HomeWizard P1): toewijzen aan een kassa, metingen ontvangen, verbruik per dag.
 *   php artisan test --filter=EnergyTest
 */
class EnergyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Enkel wat de login-middleware nodig heeft; de oorspronkelijke tabellen hebben geen migratie.
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_admin')->default(true);
            $table->timestamps();
        });
        foreach ([1, 2] as $id) {
            DB::table('tenants')->insert(['id' => $id, 'name' => "Zaak {$id}"]);
            DB::table('users')->insert(['id' => $id, 'tenant_id' => $id, 'name' => "Admin {$id}"]);
        }

        foreach (['2026_12_22_100000_create_energy_tables', '2026_12_22_200000_add_warn_above_to_energy_meters', '2026_12_22_300000_add_alarm_above_to_energy_meters'] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function loggedIn(int $id = 1): static
    {
        $auth = ['user_id' => $id, 'tenant_id' => $id];

        return $this->withSession(['frontdesk_auth' => $auth, 'backoffice_auth' => $auth]);
    }

    private function claim(): string
    {
        $this->loggedIn()->putJson('/api/backoffice/energy/meter', ['host' => '192.168.1.60'])->assertOk();

        return $this->loggedIn()->postJson('/api/frontdesk/energy/meter/claim', ['reader_name' => 'Frontdesk 1'])
            ->assertOk()->json('token');
    }

    private function push(string $token, array $readings, ?string $error = null)
    {
        return $this->postJson('/api/energy/v1/readings', ['readings' => $readings, 'error' => $error], ['Authorization' => "Bearer {$token}"]);
    }

    private function at(string $local): int
    {
        return Carbon::parse($local, 'Europe/Brussels')->getTimestamp();
    }

    public function test_claim_push_and_show(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:00:30', 'Europe/Brussels')->utc());
        $token = $this->claim();

        $this->push($token, [[
            'at' => $this->at('2026-12-22 12:00:12'), 'power_w' => 1234.6, 'import_kwh' => 1000.5, 'export_kwh' => 0,
            'gas_m3' => 500.25, 'gas_at' => '261222115500',
        ]])->assertOk()->assertJson(['stored' => 1, 'host' => '192.168.1.60']);

        $this->loggedIn()->getJson('/api/backoffice/energy')->assertOk()
            ->assertJsonPath('meter.status', 'ok')
            ->assertJsonPath('meter.reader_name', 'Frontdesk 1')
            ->assertJsonPath('latest.power_w', 1235)
            ->assertJsonPath('latest.gas_m3', 500.25)
            ->assertJsonPath('latest.gas_at', '2026-12-22T10:55:00+00:00')
            ->assertJsonMissingPath('meter.token_hash');
    }

    public function test_new_claim_and_release_revoke_the_old_token(): void
    {
        $first = $this->claim();
        $second = $this->claim();
        $this->push($first, [])->assertUnauthorized();
        $this->push($second, [])->assertOk();

        $this->loggedIn()->deleteJson('/api/backoffice/energy/meter/reader')->assertOk()->assertJsonPath('meter.status', 'unclaimed');
        $this->push($second, [])->assertUnauthorized();
        $this->push('', [])->assertUnauthorized();
    }

    public function test_same_minute_is_stored_once_and_wrong_clock_is_ignored(): void
    {
        $token = $this->claim();
        $now = now()->startOfMinute()->getTimestamp();
        $this->push($token, [['at' => $now, 'power_w' => 100], ['at' => $now + 20, 'power_w' => 200]])->assertOk();
        $this->push($token, [['at' => $now, 'power_w' => 300], ['at' => $now + 86400, 'power_w' => 1], ['at' => 1000, 'power_w' => 1]])
            ->assertOk()->assertJsonPath('stored', 1);

        $this->assertSame([300], EnergyReading::query()->pluck('power_w')->all());
    }

    public function test_usage_per_day_uses_the_first_reading_of_the_next_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:00:00', 'Europe/Brussels')->utc());
        $token = $this->claim();
        $this->push($token, [
            ['at' => $this->at('2026-12-20 00:00'), 'power_w' => 500, 'import_kwh' => 100, 'gas_m3' => 10],
            ['at' => $this->at('2026-12-20 23:59'), 'power_w' => 500, 'import_kwh' => 119, 'gas_m3' => 14],
            ['at' => $this->at('2026-12-21 00:00'), 'power_w' => 500, 'import_kwh' => 120, 'gas_m3' => 15],
            ['at' => $this->at('2026-12-21 23:00'), 'power_w' => 500, 'import_kwh' => 150, 'gas_m3' => 15],
            ['at' => $this->at('2026-12-22 11:00'), 'power_w' => 500, 'import_kwh' => 160],
        ])->assertOk();

        $days = $this->loggedIn()->getJson('/api/backoffice/energy/days?from=2026-12-20&to=2026-12-22')->assertOk()->json('days');
        $this->assertSame(['2026-12-20', '2026-12-21', '2026-12-22'], array_column($days, 'date'));
        $this->assertEquals([20, 40, 0], array_column($days, 'import_kwh'));
        $this->assertEquals([5, 0, null], array_column($days, 'gas_m3'));

        // De dag na de gevraagde periode telt mee voor het verbruik, maar komt zelf niet in de lijst.
        $days = $this->loggedIn()->getJson('/api/backoffice/energy/days?from=2026-12-20&to=2026-12-20')->json('days');
        $this->assertCount(1, $days);
        $this->assertEquals(20, $days[0]['import_kwh']);
    }

    public function test_day_curve_averages_per_five_minutes_in_belgian_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:00:00', 'Europe/Brussels')->utc());
        $token = $this->claim();
        $this->push($token, [
            ['at' => $this->at('2026-12-21 23:59'), 'power_w' => 9999],
            ['at' => $this->at('2026-12-22 00:00'), 'power_w' => 100],
            ['at' => $this->at('2026-12-22 00:04'), 'power_w' => 300],
            ['at' => $this->at('2026-12-22 00:05'), 'power_w' => 50],
        ])->assertOk();

        $this->loggedIn()->getJson('/api/backoffice/energy/day?date=2026-12-22')->assertOk()
            ->assertJsonPath('starts_at', $this->at('2026-12-22 00:00'))
            ->assertJsonPath('points', [
                ['at' => $this->at('2026-12-22 00:00'), 'power_w' => 200],
                ['at' => $this->at('2026-12-22 00:05'), 'power_w' => 50],
            ]);
    }

    public function test_status_shows_errors_and_silence(): void
    {
        Carbon::setTestNow('2026-12-22 12:00:00');
        $token = $this->claim();
        $this->assertSame('offline', EnergyMeter::query()->first()->status());

        $this->push($token, [], 'Meter niet bereikbaar')->assertOk();
        $this->assertSame('error', EnergyMeter::query()->first()->status());

        Carbon::setTestNow('2026-12-22 12:06:00');
        $this->assertSame('offline', EnergyMeter::query()->first()->status());
    }

    public function test_frontdesk_gets_current_power_and_the_limit(): void
    {
        $token = $this->claim();
        $this->loggedIn()->getJson('/api/frontdesk/energy/meter')->assertOk()
            ->assertJsonPath('latest', null)->assertJsonPath('meter.warn_above_w', null);

        $this->push($token, [['at' => now()->subMinute()->getTimestamp(), 'power_w' => 100], ['at' => now()->getTimestamp(), 'power_w' => 9200]])->assertOk();
        $this->loggedIn()->putJson('/api/backoffice/energy/meter', ['host' => '192.168.1.60', 'warn_above_w' => 8000])->assertOk();
        $this->loggedIn()->getJson('/api/frontdesk/energy/meter')->assertOk()
            ->assertJsonPath('latest.power_w', 9200)->assertJsonPath('meter.warn_above_w', 8000)->assertJsonPath('meter.status', 'ok');

        $this->loggedIn()->putJson('/api/backoffice/energy/meter', ['host' => '192.168.1.60', 'warn_above_w' => 5])->assertUnprocessable();
        $this->loggedIn()->putJson('/api/backoffice/energy/meter', ['host' => '192.168.1.60', 'warn_above_w' => null])->assertOk()
            ->assertJsonPath('meter.warn_above_w', null);
        // Grens wijzigen mag de kassa niet loskoppelen.
        $this->push($token, [])->assertOk();
    }

    public function test_alarm_limit_must_be_above_the_warning(): void
    {
        $token = $this->claim();
        $save = fn (array $limits) => $this->loggedIn()->putJson('/api/backoffice/energy/meter', ['host' => '192.168.1.60', ...$limits]);

        $save(['warn_above_w' => 15000, 'alarm_above_w' => 16000])->assertOk();
        $this->loggedIn()->getJson('/api/frontdesk/energy/meter')->assertOk()
            ->assertJsonPath('meter.warn_above_w', 15000)->assertJsonPath('meter.alarm_above_w', 16000);

        $save(['warn_above_w' => 16000, 'alarm_above_w' => 16000])->assertUnprocessable()->assertJsonValidationErrors('alarm_above_w');
        // Ook als maar één grens meegestuurd wordt.
        $save(['warn_above_w' => 17000])->assertUnprocessable();
        $save(['alarm_above_w' => 5])->assertUnprocessable();
        $this->assertSame(15000, EnergyMeter::query()->first()->warn_above_w);

        $save(['warn_above_w' => null, 'alarm_above_w' => 9000])->assertOk();
        $save(['warn_above_w' => 9000, 'alarm_above_w' => null])->assertOk()->assertJsonPath('meter.alarm_above_w', null);
        $this->push($token, [])->assertOk();
    }

    public function test_migration_gives_existing_meters_limits_but_keeps_a_chosen_one(): void
    {
        $path = ['--path' => 'database/migrations/2026_12_22_300000_add_alarm_above_to_energy_meters.php', '--force' => true];
        Artisan::call('migrate:rollback', $path);
        foreach ([1 => null, 2 => 9000, 3 => 20000] as $tenant => $warn) {
            DB::table('energy_meters')->insert(['tenant_id' => $tenant, 'host' => '192.168.1.60', 'warn_above_w' => $warn]);
        }
        Artisan::call('migrate', $path);

        $this->assertEquals(
            [[15000, 16000], [9000, 16000], [20000, null]],
            EnergyMeter::query()->orderBy('tenant_id')->get()->map(fn ($m) => [$m->warn_above_w, $m->alarm_above_w])->all(),
        );
    }

    public function test_tenants_are_separated_and_login_is_required(): void
    {
        $this->claim();
        $this->loggedIn(2)->getJson('/api/backoffice/energy')->assertOk()->assertJsonPath('meter', null);
        $this->loggedIn(2)->postJson('/api/frontdesk/energy/meter/claim')->assertNotFound();
        $this->flushSession();
        $this->getJson('/api/backoffice/energy')->assertUnauthorized();
        $this->getJson('/api/frontdesk/energy/meter')->assertUnauthorized();
    }
}
