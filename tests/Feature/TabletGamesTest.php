<?php

namespace Tests\Feature;

use App\Models\TabletGame;
use App\Models\VenueDevice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
            $table->string('device_admin_pin')->nullable();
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
            '2026_12_29_200000_add_tablet_pc_to_venue_devices',
            '2026_12_29_300000_add_orientation_to_tablet_games',
            '2026_12_29_400000_set_fixed_room_for_tubegames',
            '2026_12_29_500000_add_display_and_artwork_to_tablets',
            '2026_12_29_600000_rename_tablet_closed_at_to_tablet_off_at',
        ] as $file) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$file}.php", '--force' => true]);
        }

        foreach ([[1, 1, 'playscope', 'Lounge'], [2, 1, 'playscope', 'Zaal'], [3, 2, 'playscope', 'Andere zaak'],
            [4, 1, 'tablet', 'Tablet 10'], [5, 1, 'tablet', 'Tablet 2'], [6, 2, 'tablet', 'Tablet elders']] as [$id, $tenant, $type, $name]) {
            VenueDevice::create(['id' => $id, 'tenant_id' => $tenant, 'type' => $type, 'name' => $name,
                'token_hash' => VenueDevice::hashSecret("toestel{$id}"), 'is_active' => true]);
        }
        $auth = ['user_id' => 1, 'tenant_id' => 1];
        $this->withSession(['backoffice_auth' => $auth, 'frontdesk_auth' => $auth, 'staff_auth' => $auth]);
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

        DB::table('venue_devices')->where('id', 5)->update(['tablet_off_at' => now()]);
        $m = require database_path('migrations/2026_12_29_600000_rename_tablet_closed_at_to_tablet_off_at.php');
        $m->down();
        $m->down();
        $this->assertTrue(Schema::hasColumn('venue_devices', 'tablet_closed_at'));
        DB::table('venue_devices')->where('id', 5)->update(['tablet_closed_at' => now()]);
        $m->up();
        $m->up();
        $this->assertNull(DB::table('venue_devices')->where('id', 5)->value('tablet_off_at'));   // niemand gaat vanzelf uit
        $m->down();

        $m = require database_path('migrations/2026_12_29_500000_add_display_and_artwork_to_tablets.php');
        $m->up();
        $m->down();
        $m->down();
        $this->assertFalse(Schema::hasColumn('tablet_games', 'logo_path') || Schema::hasColumn('venue_devices', 'tablet_brightness'));
    }

    public function test_vaste_kamer_van_de_zaak(): void
    {
        $this->getJson(self::API)->assertJsonPath('games.1.default_room', 'GAME')->assertJsonPath('games.0.default_room', null);
        $this->start(['pc_id' => 1, 'room' => 'GAME'])->assertOk()->assertJsonPath('launched.0.url', 'https://tubegames.playmix.be/GAME?wait');

        // Tweede pc met een gewone code: eenmalig, de volgende keer staat er weer GAME.
        $this->start(['pc_id' => 2, 'room' => 'BCDF'])->assertOk()->assertJsonPath('games.1.default_room', 'GAME');
        $this->assertSame([], $this->tube()->rooms);
    }

    public function test_kamer_wordt_per_pc_onthouden_zonder_vaste_kamer(): void
    {
        $this->tube()->update(['default_room' => null]);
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
        $this->assertNull($this->tube()->default_room);
    }

    public function test_enkel_eigen_pcs_en_met_code(): void
    {
        $this->start(['pc_id' => 3, 'room' => 'KWTR'])->assertNotFound();   // pc van een andere zaak
        $this->start(['pc_id' => 4, 'room' => 'KWTR'])->assertNotFound();   // een tablet is geen pc
        $this->start(['pc_id' => 1, 'room' => ''])->assertStatus(422);
        $this->assertSame([], $this->tube()->rooms);
        $this->assertSame(0, DB::table('venue_device_commands')->count());
    }

    /** Heartbeat van een toestel; bij een tablet komt start_url terug. */
    private function beat(int $id, ?string $game = null): ?string
    {
        return $this->withToken("toestel{$id}")->postJson('/api/device/v1/heartbeat', $id < 4
            ? ['state' => ['status' => $game ? 'playing' : 'idle', 'game' => $game]] : ['app_version' => '1'])
            ->assertOk()->json('settings.start_url');
    }

    public function test_frontdesk_en_staff_zien_en_starten_hetzelfde(): void
    {
        foreach (['/api/frontdesk/floor/tablets', '/api/staff/tablets'] as $i => $url) {
            $res = $this->getJson($url)->assertOk();
            $this->assertSame(['Tablet 2', 'Tablet 10'], array_column($res->json('tablets'), 'name'));
            $this->assertSame(['Lounge', 'Zaal'], array_column($res->json('pcs'), 'name'));

            $this->postJson("{$url}/launch", ['game_id' => $this->tube()->id, 'room' => 'KWTR', 'pc_id' => $i + 1, 'device_ids' => [5, 6]])
                ->assertOk()->assertJsonCount(1, 'launched')
                ->assertJsonPath('tablets.0.game', 'TubeGames')->assertJsonPath('tablets.0.pc_id', $i + 1)
                ->assertJsonPath('tablets.1.game', null);
        }
        $this->assertNull(VenueDevice::find(6)->start_url);   // tablet van een andere zaak
        $this->withSession(['frontdesk_auth' => null, 'staff_auth' => null]);
        $this->getJson('/api/frontdesk/floor/tablets')->assertUnauthorized();
        $this->getJson('/api/staff/tablets')->assertUnauthorized();
    }

    public function test_tablets_gaan_terug_als_het_spel_stopt(): void
    {
        $url = 'https://tubegames.playmix.be/KWTR?wait';
        $this->beat(1, 'Portal 2');
        $this->start(['pc_id' => 1, 'room' => 'KWTR']);
        $this->assertSame($url, $this->beat(4));

        $this->travel(1)->hours();                       // nog niet gestart, en eerst stopt een ander spel: wachten
        $this->beat(1);
        $this->assertSame($url, $this->beat(4));

        $this->beat(1, 'TubeGames');
        $this->travel(1)->minutes();
        $this->beat(1, 'TubeGames');
        $this->beat(1);                                  // gestopt, en meteen herstart
        $this->assertSame($url, $this->beat(4));
        $this->travel(10)->seconds();
        $this->beat(1, 'TubeGames');
        $this->travel(50)->seconds();
        $this->assertSame($url, $this->beat(4));

        $this->beat(1);                                  // gestopt
        $this->assertSame($url, $this->beat(4));
        $this->travel(31)->seconds();
        $this->assertNull($this->beat(4));
        $this->assertNull(VenueDevice::find(4)->tablet_pc_id);
        $this->assertNull($this->beat(5));
    }

    public function test_pc_weg_of_andere_pagina(): void
    {
        $this->start(['pc_id' => 1, 'room' => 'KWTR']);
        $this->beat(1, 'TubeGames');
        $this->travel(5)->minutes();                     // netwerk van de pc hapert: de groep speelt verder
        $this->assertNotNull($this->beat(4));
        VenueDevice::find(5)->forceFill(['start_url' => 'https://playdrive.be/iets'])->save();
        $this->travel(6)->minutes();
        $this->assertNull($this->beat(4));
        $this->assertSame('https://playdrive.be/iets', $this->beat(5));
    }

    public function test_schermstand_per_game(): void
    {
        $stand = fn (int $id) => $this->withToken("toestel{$id}")->postJson('/api/device/v1/heartbeat', ['app_version' => '1'])
            ->assertOk()->json('settings.orientation');
        $this->assertSame(['landscape', 'portrait'], array_column($this->getJson(self::API)->json('games'), 'orientation'));
        $this->assertSame('landscape', $stand(4));       // wachtscherm

        $this->start(['pc_id' => 1, 'room' => 'KWTR'])->assertOk();
        $this->assertSame('portrait', $stand(4));
        $this->assertSame('portrait', DB::table('venue_device_commands')->pluck('payload')->map(fn ($p) => json_decode($p)->orientation)->unique()->sole());

        // Wijzigen geldt meteen, ook voor tablets die er al op staan (en vóór deze versie gestart zijn).
        VenueDevice::whereKey(4)->update(['tablet_game_id' => null]);
        $game = $this->tube();
        $this->putJson(self::API . "/{$game->id}", ['name' => 'TubeGames', 'url' => $game->url, 'orientation' => 'schuin'])->assertStatus(422);
        $this->putJson(self::API . "/{$game->id}", ['name' => 'TubeGames', 'url' => $game->url])->assertOk()->assertJsonPath('orientation', 'portrait');
        $this->putJson(self::API . "/{$game->id}", ['name' => 'TubeGames', 'url' => $game->url, 'orientation' => 'landscape'])->assertOk();
        $this->assertSame('landscape', $stand(4));

        $this->postJson(self::API, ['name' => 'Nieuw', 'url' => 'https://nieuw.playmix.be'])->assertCreated()->assertJsonPath('orientation', 'landscape');
    }

    /** Een tablet met de nieuwe app: meldt zijn helderheid en volume, en krijgt de gewenste terug. */
    private function shine(int $id, array $telemetry = []): array
    {
        return $this->withToken("toestel{$id}")->postJson('/api/device/v1/heartbeat', [
            'telemetry' => $telemetry + ['battery' => 80, 'charging' => false, 'brightness' => 70, 'volume' => 33],
        ])->assertOk()->json('settings');
    }

    private function queued(string $command): array
    {
        return DB::table('venue_device_commands')->where('command', $command)->orderBy('id')->get()
            ->mapWithKeys(fn ($c) => [$c->venue_device_id => json_decode((string) $c->payload, true)])->all();
    }

    public function test_helderheid_en_volume(): void
    {
        $url = '/api/frontdesk/floor/tablets';
        $settings = $this->shine(5);
        $this->assertSame([null, null, null], [$settings['brightness'], $settings['idle_brightness'], $settings['volume']]);
        $this->beat(4);                                  // oudere app: kent het nog niet
        $this->getJson($url)->assertOk()
            ->assertJsonPath('tablets.0.has_display', true)->assertJsonPath('tablets.0.brightness', 70)->assertJsonPath('tablets.0.volume', 33)
            ->assertJsonPath('tablets.1.has_display', false)->assertJsonPath('tablets.1.brightness', null);

        // Niets gekozen = allemaal. De opdracht gaat enkel naar wie ze kent, de rest volgt met de heartbeat.
        $this->postJson("{$url}/display", ['brightness' => 40, 'volume' => 70])->assertOk()->assertJsonPath('tablets.0.brightness', 40);
        $this->assertSame([5 => ['brightness' => 40, 'idle_brightness' => null, 'volume' => 70, 'off' => null, 'set_volume' => true]], $this->queued('display'));
        $this->assertSame(40, $this->shine(4)['brightness']);
        $this->assertNull(VenueDevice::find(6)->tablet_brightness);

        // Volume: eerst wat gevraagd is, dan wat de tablet meldt als iemand op de knoppen drukt.
        $volume = fn () => $this->getJson($url)->json('tablets.0.volume');
        $this->assertSame(70, $volume());
        $this->shine(5, ['volume' => 73, 'volume_set' => 70]);
        $this->assertSame(70, $volume());
        $this->shine(5, ['volume' => 27, 'volume_set' => 70]);
        $this->assertSame(27, $volume());

        // Vanzelf dimmen, enkel voor de gekozen tablet, en ook vanuit de staff-app.
        $this->postJson('/api/staff/tablets/display', ['device_ids' => [5, 6], 'auto_dim' => true])->assertOk()
            ->assertJsonPath('tablets.0.auto_dim', true)->assertJsonPath('tablets.1.auto_dim', false);
        $this->assertSame(20, $this->shine(5)['idle_brightness']);
        $this->assertFalse(VenueDevice::find(6)->tablet_auto_dim);

        $this->postJson("{$url}/display", ['device_ids' => [5]])->assertStatus(422);
        $this->postJson("{$url}/display", ['brightness' => 0])->assertStatus(422);
    }

    public function test_tablets_uit_en_weer_aan(): void
    {
        $url = '/api/frontdesk/floor/tablets';
        $this->shine(5);
        $this->shine(4);
        $this->start(['pc_id' => 1, 'room' => 'KWTR']);

        // Zaal sluiten: niets gekozen = allemaal. Van een andere zaak blijf je af.
        $this->postJson("{$url}/power", [])->assertStatus(422);
        $this->postJson("{$url}/power", ['on' => false])->assertOk()->assertJsonPath('count', 2)
            ->assertJsonPath('tablets.0.off', true)->assertJsonPath('tablets.0.asleep', false)->assertJsonPath('tablets.0.game', null);
        $this->postJson("{$url}/power", ['on' => false])->assertOk()->assertJsonPath('count', 0);
        $off = $this->queued('display')[5]['off'];
        $this->assertIsInt($off);
        $settings = $this->shine(5);
        $this->assertSame([null, 5, $off], [$settings['start_url'], $settings['idle_brightness'], $settings['off']]);
        $this->assertNull(VenueDevice::find(6)->tablet_off_at);

        // Hij slaapt en meldt zich maar om de 10 minuten: toch niet "niet bereikbaar", tot hij te lang zwijgt.
        $this->shine(5, ['off' => true]);
        $this->travel(15)->minutes();
        $this->getJson($url)->assertJsonPath('tablets.0.online', true)->assertJsonPath('tablets.0.asleep', true)->assertJsonPath('tablets.1.online', false);
        $this->travel(30)->minutes();
        $this->getJson($url)->assertJsonPath('tablets.0.online', false);

        // Een bericht heeft geen zin op een zwart scherm.
        $this->shine(5, ['off' => true]);
        $this->postJson("{$url}/commands", ['device_ids' => [5], 'command' => 'identify'])->assertStatus(422);

        // Helderheid wijzigen zet niets aan. Iemand zet hem op de tablet zelf aan: enkel als het om deze keer gaat.
        $this->postJson("{$url}/display", ['device_ids' => [5], 'brightness' => 60])->assertJsonPath('tablets.0.off', true);
        $this->assertSame($off, $this->shine(5, ['off' => true, 'woken' => $off - 50])['off']);
        $this->assertNull($this->shine(5, ['off' => false, 'woken' => $off])['off']);
        $this->getJson($url)->assertJsonPath('tablets.0.off', false)->assertJsonPath('tablets.1.off', true);

        // Aanzetten vanuit PlayDrive, of door er een spel op te zetten.
        $this->postJson('/api/staff/tablets/power', ['device_ids' => [4], 'on' => true])->assertOk()->assertJsonPath('count', 1);
        $this->assertNull($this->shine(4)['off']);
        $this->postJson('/api/staff/tablets/power', ['device_ids' => [4, 6], 'on' => false])->assertOk()->assertJsonPath('count', 1);
        $this->start(['pc_id' => 1, 'room' => 'KWTR', 'device_ids' => [4]]);
        $settings = $this->shine(4);
        $this->assertSame([null, null], [$settings['off'], $settings['idle_brightness']]);
    }

    public function test_bediening_van_de_gekozen_tablets(): void
    {
        $send = fn (array $body) => $this->postJson('/api/frontdesk/floor/tablets/commands', $body);
        $send(['device_ids' => [5], 'command' => 'reload'])->assertStatus(422);   // niet bereikbaar
        $this->beat(5);
        $this->withToken('toestel6')->postJson('/api/device/v1/heartbeat', [])->assertOk();

        $send(['device_ids' => [4, 5, 6], 'command' => 'identify'])->assertCreated()->assertJsonPath('count', 1);
        $this->assertSame([5 => ['text' => 'Tablet 2', 'seconds' => 15]], $this->queued('message'));
        $send(['device_ids' => [5], 'command' => 'message'])->assertStatus(422);
        $send(['device_ids' => [5], 'command' => 'message', 'payload' => ['text' => ' Nog 5 minuten ', 'seconds' => 30]])->assertCreated();
        $this->assertSame(['text' => 'Nog 5 minuten', 'seconds' => 30], $this->queued('message')[5]);
        $send(['device_ids' => [5], 'command' => 'set_url'])->assertStatus(422);
        $send(['device_ids' => [], 'command' => 'reload'])->assertStatus(422);

        DB::table('tenants')->where('id', 1)->update(['device_admin_pin' => \App\Domain\Setups\DeviceAdminPin::hash('2468')]);
        $this->getJson('/api/frontdesk/floor/tablets')->assertJsonPath('admin_pin_set', true);
        $send(['device_ids' => [5], 'command' => 'reboot', 'pin' => '1111'])->assertStatus(422);
        $send(['device_ids' => [5], 'command' => 'reboot', 'pin' => '2468'])->assertCreated();
        $this->assertArrayHasKey(5, $this->queued('reboot'));
    }

    public function test_logo_en_achtergrond(): void
    {
        Storage::fake('local');
        $game = $this->tube();
        $this->getJson(self::API)->assertJsonPath('games.1.logo_url', 'https://tubegames.playmix.be/img/logo.webp')->assertJsonPath('games.0.logo_url', null);

        $url = self::API . "/{$game->id}/artwork/logo";
        $this->post($url, ['file' => UploadedFile::fake()->create('logo.txt', 1)], ['Accept' => 'application/json'])->assertStatus(422);
        $first = $this->post($url, ['file' => UploadedFile::fake()->image('logo.png', 400, 200)])->assertOk()->json('logo_url');
        $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/png');
        $second = $this->post($url, ['file' => UploadedFile::fake()->image('nieuw.jpg', 400, 200)])->assertOk()->json('logo_url');
        $this->assertNotSame($first, $second);
        $this->assertCount(1, Storage::disk('local')->allFiles('tablet-games'));   // het oude is weg

        $this->deleteJson($url)->assertOk()->assertJsonPath('logo_url', null);
        $this->assertSame([], Storage::disk('local')->allFiles('tablet-games'));
        $this->post(self::API . "/{$game->id}/artwork/orientation")->assertNotFound();
        $this->post(self::API . "/{$this->tube(2)->id}/artwork/logo", ['file' => UploadedFile::fake()->image('x.png', 40, 40)])->assertNotFound();
        $this->get('/media/tablet-games/999/logo')->assertNotFound();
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
