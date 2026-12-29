<?php

namespace Tests\Feature;

use App\Models\TabletGame;
use App\Models\VenueDevice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Tablets bedienen: TubeGames met een vaste kamer per pc.
 *   php artisan test --filter=TabletGamesTest
 */
class TabletGamesTest extends TestCase
{
    private const API = '/api/backoffice/tablet-games';

    protected function setUp(): void
    {
        parent::setUp();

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
        foreach ([
            '2026_10_29_100000_create_setups_and_venue_devices_tables',
            '2026_11_02_300000_create_venue_device_commands_table',
            '2026_12_04_100000_add_tablet_fields_to_venue_devices_table',
            '2026_12_04_200000_create_tablet_games_table',
            '2026_12_29_100000_add_tubegames_to_tablet_games',
        ] as $file) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$file}.php", '--force' => true]);
        }

        foreach ([[1, 1, 'playscope', 'Lounge'], [2, 1, 'playscope', 'Zaal'], [3, 2, 'playscope', 'Andere zaak'],
            [4, 1, 'tablet', 'Tablet 10'], [5, 1, 'tablet', 'Tablet 2'], [6, 2, 'tablet', 'Tablet elders']] as [$id, $tenant, $type, $name]) {
            VenueDevice::create(['id' => $id, 'tenant_id' => $tenant, 'type' => $type, 'name' => $name,
                'token_hash' => VenueDevice::hashSecret("toestel{$id}"), 'is_active' => true]);
        }
        $this->withSession(['backoffice_auth' => ['user_id' => 1, 'tenant_id' => 1]]);
    }

    private function tube(int $tenant = 1): TabletGame
    {
        return TabletGame::where('tenant_id', $tenant)->where('name', 'TubeGames')->sole();
    }

    private function start(array $payload)
    {
        return $this->postJson(self::API . '/launch', $payload + ['game_id' => $this->tube()->id, 'device_ids' => [4, 5]]);
    }

    public function test_tubegames_staat_naast_orbles(): void
    {
        $res = $this->getJson(self::API)->assertOk();

        $this->assertSame(['ORBLES', 'TubeGames'], array_column($res->json('games'), 'name'));
        $this->assertSame([false, true], array_column($res->json('games'), 'per_pc'));
        $this->assertSame(['Lounge', 'Zaal'], array_column($res->json('pcs'), 'name'));
        $this->assertStringContainsString('"rooms":{}', $res->getContent());
    }

    public function test_migratie_twee_keer_en_terug(): void
    {
        $m = require database_path('migrations/2026_12_29_100000_add_tubegames_to_tablet_games.php');
        $m->up();
        $this->assertSame(4, TabletGame::count());
        $m->down();
        $this->assertSame(['ORBLES', 'ORBLES'], TabletGame::pluck('name')->all());
        $this->assertFalse(Schema::hasColumn('tablet_games', 'rooms'));
    }

    public function test_kamer_wordt_per_pc_onthouden(): void
    {
        $this->start(['pc_id' => 1, 'room' => 'kwtr'])->assertOk()
            ->assertJsonPath('launched.0.name', 'Tablet 2')
            ->assertJsonPath('launched.0.url', 'https://tubegames.playmix.be/KWTR?wait');
        $this->assertSame('https://tubegames.playmix.be/KWTR?wait', VenueDevice::find(4)->start_url);
        $this->assertSame(2, DB::table('venue_device_commands')->count());

        $res = $this->start(['pc_id' => 2, 'room' => 'BCDF'])->assertOk();
        $this->assertEquals(['1' => 'KWTR', '2' => 'BCDF'], $res->json('games.1.rooms'));

        // Een code hoort bij één pc: verhuist ze, dan is de oude pc ze kwijt.
        $this->start(['pc_id' => 2, 'room' => 'KWTR'])->assertOk();
        $this->assertSame([2 => 'KWTR'], $this->tube()->rooms);
    }

    public function test_enkel_eigen_pcs_en_met_code(): void
    {
        $this->start(['pc_id' => 3, 'room' => 'KWTR'])->assertNotFound();   // pc van een andere zaak
        $this->start(['pc_id' => 4, 'room' => 'KWTR'])->assertNotFound();   // een tablet is geen pc
        $this->start(['pc_id' => 1, 'room' => ''])->assertStatus(422);
        $this->assertSame([], $this->tube()->rooms);
        $this->assertSame(0, DB::table('venue_device_commands')->count());
    }

    public function test_orbles_blijft_zoals_het_was(): void
    {
        $orbles = TabletGame::where('tenant_id', 1)->where('name', 'ORBLES')->sole();
        $this->start(['game_id' => $orbles->id, 'room' => 'game'])->assertOk()
            ->assertJsonPath('launched.1.url', 'https://orbles.playmix.be/GAME?wait')
            ->assertJsonPath('games.0.default_room', 'GAME')
            ->assertJsonPath('games.0.rooms', null);
        $this->start(['game_id' => null])->assertOk()->assertJsonPath('launched.0.url', null);
    }
}
