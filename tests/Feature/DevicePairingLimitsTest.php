<?php

namespace Tests\Feature;

use App\Models\VenueDevice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Koppelen op dezelfde wifi als een zaal vol toestellen: elk zijn eigen teller (AppServiceProvider).
 *   php artisan test --filter=DevicePairingLimitsTest
 */
class DevicePairingLimitsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);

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
        DB::table('tenants')->insert(['id' => 1, 'name' => 'Zaak']);
        DB::table('users')->insert([['id' => 1, 'tenant_id' => 1, 'name' => 'Admin', 'is_admin' => true], ['id' => 2, 'tenant_id' => 1, 'name' => 'Admin 2', 'is_admin' => true]]);
        foreach ([
            '2026_10_29_100000_create_setups_and_venue_devices_tables',
            '2026_11_02_300000_create_venue_device_commands_table',
            '2026_12_04_100000_add_tablet_fields_to_venue_devices_table',
        ] as $file) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$file}.php", '--force' => true]);
        }
        foreach ([1, 2] as $id) {
            VenueDevice::create(['id' => $id, 'tenant_id' => 1, 'type' => 'playscope', 'name' => "Pc {$id}",
                'token_hash' => VenueDevice::hashSecret("toestel{$id}"), 'is_active' => true]);
        }
        $this->withSession(['staff_auth' => ['user_id' => 1, 'tenant_id' => 1]]);
    }

    private function busyVenue(): void
    {
        foreach ([1, 2] as $id) {
            for ($i = 0; $i < 70; $i++) {
                $this->withToken("toestel{$id}")->getJson('/api/device/v1/commands')->assertOk();
            }
        }
    }

    public function test_koppelen_lukt_in_een_drukke_zaal(): void
    {
        $this->busyVenue();

        $code = $this->postJson('/api/device/v1/pair/start', ['type' => 'tablet', 'hostname' => 'SM-X133 ab12', 'platform' => 'android'])
            ->assertSuccessful()->json('pairing_code');
        $this->getJson("/api/staff/devices/pairing/{$code}")->assertOk()->assertJsonPath('type', 'tablet');
        $this->postJson('/api/staff/devices/claim', ['pairing_code' => $code, 'name' => 'Tablet 3'])->assertCreated();
    }

    public function test_codes_raden_blijft_begrensd_per_medewerker(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->getJson("/api/staff/devices/pairing/XXXX{$i}")->assertNotFound();
        }
        $this->getJson('/api/staff/devices/pairing/XXXX')->assertStatus(429)
            ->assertJsonPath('message', 'Even te veel pogingen. Wacht een minuutje en probeer dan opnieuw.');

        // Een collega op dezelfde wifi merkt daar niets van.
        $this->withSession(['staff_auth' => ['user_id' => 2, 'tenant_id' => 1]])->getJson('/api/staff/devices/pairing/XXXX')->assertNotFound();
    }

    public function test_een_toestel_dat_op_hol_slaat_treft_enkel_zichzelf(): void
    {
        for ($i = 0; $i < 300; $i++) {
            $this->withToken('toestel1')->getJson('/api/device/v1/commands')->assertOk();
        }
        $this->withToken('toestel1')->getJson('/api/device/v1/commands')->assertStatus(429);
        $this->withToken('toestel2')->getJson('/api/device/v1/commands')->assertOk();
    }
}
