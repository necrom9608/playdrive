<?php

namespace Tests\Feature;

use App\Models\ArcadeSource;
use App\Models\OwnGame;
use App\Models\VenueDevice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Eigen spellen: server in de zaak → PlayDrive → toestellen.
 *   php artisan test --filter=OwnGamesTest
 */
class OwnGamesTest extends TestCase
{
    private const URLS = ['http://gameinnserver.lan:8091/geheim', 'http://192.168.1.5:8091/geheim'];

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
        Schema::create('arcade_sources', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->char('token_hash', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_host')->nullable();
            $table->timestamps();
        });
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_10_29_100000_create_setups_and_venue_devices_tables.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_28_100000_create_own_games_tables.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_30_100000_add_auto_update_to_own_games.php', '--force' => true]);

        foreach ([1, 2] as $id) {
            DB::table('tenants')->insert(['id' => $id, 'name' => "Zaak {$id}"]);
            DB::table('users')->insert(['id' => $id, 'tenant_id' => $id, 'name' => "Admin {$id}"]);
            ArcadeSource::create(['tenant_id' => $id, 'name' => 'Server', 'token_hash' => ArcadeSource::hashToken("server{$id}"), 'is_active' => true]);
        }
        foreach ([[1, 1, 'Test-pc', 'linux'], [2, 1, 'Lounge', 'linux'], [3, 1, 'Lightgun', 'windows'], [4, 2, 'Andere zaak', 'linux']] as [$id, $tenant, $name, $platform]) {
            VenueDevice::create(['id' => $id, 'tenant_id' => $tenant, 'type' => 'playscope', 'name' => $name, 'platform' => $platform,
                'token_hash' => VenueDevice::hashSecret("toestel{$id}"), 'is_active' => true]);
        }
        VenueDevice::find(1)->forceFill(['own_games_test' => true])->save();
    }

    private function server(array $games, int $id = 1): TestResponse
    {
        return $this->withToken("server{$id}")->postJson('/api/arcade/v1/own-games', [
            'source' => ['host' => 'gameinnserver', 'version' => '1'], 'base_urls' => self::URLS,
            'disk' => ['free' => 190_000_000_000, 'total' => 500_000_000_000],
            'games' => collect($games)->map(fn ($builds, $key) => [
                'id' => $key, 'name' => strtoupper($key), 'note' => null, 'error' => false,
                'versions' => array_map(fn ($b) => ['build' => (int) $b, 'platform' => str_ends_with((string) $b, 'w') ? 'windows' : 'linux',
                    'size' => 1000, 'manifest_sha256' => hash('sha256', "{$key}{$b}")], $builds),
            ])->values()->all(),
        ]);
    }

    /** @return array<string, int> wat er volgens PlayDrive moet staan */
    private function device(int $id, array $games = [], string $platform = 'linux'): array
    {
        return $this->withToken("toestel{$id}")->postJson('/api/device/v1/own-games', [
            'platform' => $platform, 'disk' => ['free' => 1, 'total' => 2], 'ports_open' => true, 'games' => $games,
        ])->assertOk()->json();
    }

    private function wants(int $id, string $platform = 'linux'): array
    {
        return collect($this->device($id, [], $platform)['install'])->pluck('build', 'id')->all();
    }

    private function admin(string $method, string $url, array $data = [], int $id = 1): TestResponse
    {
        $auth = ['user_id' => $id, 'tenant_id' => $id];

        return $this->withSession(['frontdesk_auth' => $auth, 'backoffice_auth' => $auth])
            ->json($method, "/api/backoffice/own-games{$url}", $data);
    }

    /** Alle spellen vastzetten: versies pas na release() naar de gewone toestellen. */
    private function manual(): void
    {
        OwnGame::query()->update(['auto_update' => false, 'released_build' => null]);
    }

    private function tick(string $game, array $devices, bool $wanted = true): void
    {
        $id = OwnGame::where('key', $game)->value('id');
        foreach ($devices as $d) {
            $this->admin('PUT', "/{$id}/devices/{$d}", ['wanted' => $wanted])->assertOk();
        }
    }

    public function test_nieuwe_versie_gaat_vanzelf_naar_alle_toestellen(): void
    {
        $this->server(['orbles' => [31]])->assertOk();
        $this->assertSame([], $this->wants(2), 'niet aangevinkt = niets installeren');
        $this->tick('orbles', [1, 2]);
        $this->assertSame(['orbles' => 31], $this->wants(2));

        $this->server(['orbles' => [31, 32]])->assertJsonPath('keep.orbles', [32]);
        $this->assertSame(['orbles' => 32], $this->wants(1));
        $this->assertSame(['orbles' => 32], $this->wants(2));
        $this->admin('GET', '')->assertJsonPath('games.0.auto_update', true)->assertJsonPath('games.0.released_build', 32);
        $this->assertSame([], $this->wants(3, 'windows'), 'niet aangevinkt');
    }

    public function test_vanzelf_en_teruggezet(): void
    {
        $this->server(['orbles' => [31, 32]]);
        $this->tick('orbles', [2]);
        $id = OwnGame::value('id');

        // slechte versie: overslaan, en ze komt niet terug bij de volgende melding van de server
        $this->admin('POST', "/{$id}/rollback", ['build' => 31])->assertOk()->assertJsonPath('games.0.released_build', 31);
        $this->server(['orbles' => [31, 32]]);
        $this->assertSame(['orbles' => 31], $this->wants(2));
        $this->admin('POST', "/{$id}/restore", ['build' => 32]);
        $this->assertSame(['orbles' => 32], $this->wants(2));

        // de volgende versie komt wel weer vanzelf
        $this->admin('POST', "/{$id}/rollback", ['build' => 31]);
        $this->server(['orbles' => [31, 32, 33]]);
        $this->assertSame(['orbles' => 33], $this->wants(2));
    }

    public function test_vastzetten_en_weer_vanzelf(): void
    {
        $this->server(['orbles' => [31]]);
        $this->tick('orbles', [1, 2]);
        $id = OwnGame::value('id');
        $this->admin('PUT', "/{$id}/auto-update", ['auto' => false])->assertOk()->assertJsonPath('games.0.auto_update', false);
        $this->server(['orbles' => [31, 32]]);
        $this->assertSame(['orbles' => 32], $this->wants(1), 'testtoestel');
        $this->assertSame(['orbles' => 31], $this->wants(2), 'vastgezet');
        $this->admin('PUT', "/{$id}/auto-update", ['auto' => true])->assertJsonPath('games.0.released_build', 32);
        $this->assertSame(['orbles' => 32], $this->wants(2));
        $this->admin('PUT', "/{$id}/auto-update", ['auto' => false], 2)->assertNotFound();
    }

    public function test_vrijgave_blijft_als_een_versie_even_wegvalt(): void
    {
        $this->server(['orbles' => [31, 32]]);
        $this->tick('orbles', [2]);
        $this->server(['orbles' => [31]]);
        $this->admin('GET', '')->assertJsonPath('games.0.released_build', 32);
        $this->server(['orbles' => [31, 32]]);
        $this->assertSame(['orbles' => 32], $this->wants(2));
    }

    public function test_testtoestel_eerst_dan_alle_toestellen(): void
    {
        $this->server(['orbles' => [31]])->assertOk();
        $this->manual();
        $this->assertSame([], $this->wants(1), 'niets aangevinkt = niets installeren');

        $this->tick('orbles', [1, 2]);
        $reply = $this->device(1);
        $this->assertSame(self::URLS, $reply['base_urls']);
        $this->assertSame(['id' => 'orbles', 'name' => 'ORBLES', 'build' => 31, 'size' => 1000, 'manifest_sha256' => hash('sha256', 'orbles31')], $reply['install'][0]);
        $this->assertSame([], $this->wants(2), 'nog niet vrijgegeven');

        $id = OwnGame::value('id');
        $this->admin('POST', "/{$id}/release", ['build' => 31])->assertOk()->assertJsonPath('games.0.released_build', 31);
        $this->assertSame(['orbles' => 31], $this->wants(2));

        $this->server(['orbles' => [31, 32]])->assertOk();
        $this->assertSame(['orbles' => 32], $this->wants(1));
        $this->assertSame(['orbles' => 31], $this->wants(2));
        $this->admin('POST', "/{$id}/release", ['build' => 99])->assertStatus(422);
    }

    public function test_vorige_versie_terugzetten(): void
    {
        $this->server(['orbles' => [31, 32, 33]]);
        $this->manual();
        $this->tick('orbles', [1, 2]);
        $id = OwnGame::value('id');
        $this->admin('POST', "/{$id}/release", ['build' => 32]);
        $this->admin('GET', '')->assertJsonPath('games.0.can_rollback', true);

        $this->admin('POST', "/{$id}/rollback", ['build' => 31])->assertOk()->assertJsonPath('games.0.can_rollback', false);
        $this->assertSame(['orbles' => 31], $this->wants(1));
        $this->assertSame(['orbles' => 31], $this->wants(2));

        // een nieuwere versie gaat gewoon weer eerst naar het testtoestel; de teruggedraaide blijven weg
        $this->server(['orbles' => [31, 32, 33, 34]]);
        $this->assertSame(['orbles' => 34], $this->wants(1));
        $this->assertSame(['orbles' => 31], $this->wants(2));

        // enkel de nieuwste (nog niet vrijgegeven) overslaan laat de vrijgegeven versie staan
        $this->admin('POST', "/{$id}/restore", ['build' => 32]);
        $this->admin('POST', "/{$id}/rollback", ['build' => 32])->assertJsonPath('games.0.released_build', 31);
        $this->assertSame(['orbles' => 32], $this->wants(1));
        $this->assertSame(['orbles' => 31], $this->wants(2));
    }

    public function test_verwijderen_enkel_na_uitvinken(): void
    {
        $this->server(['orbles' => [31]]);
        $this->tick('orbles', [1]);
        $on = [['id' => 'orbles', 'build' => 31, 'state' => 'installed']];
        $this->device(1, $on);

        // een spel dat niet via PlayDrive beheerd wordt, komt in geen enkele lijst
        $reply = $this->device(1, [...$on, ['id' => 'zelfgezet', 'build' => 1]]);
        $this->assertSame([], $reply['remove']);

        // server kent het spel even niet meer: blijft staan
        $this->server([]);
        $reply = $this->device(1, $on);
        $this->assertSame([[], []], [$reply['install'], $reply['remove']]);

        $this->tick('orbles', [1], false);
        $this->assertSame(['orbles'], $this->device(1, $on)['remove']);
        $this->admin('GET', '')->assertJsonPath('games.0.devices.2.removing', true);   // op naam: Lightgun, Lounge, Test-pc
    }

    public function test_verwijderd_en_opnieuw_aangevinkt(): void
    {
        $this->server(['orbles' => [31]]);
        $this->tick('orbles', [1]);
        $this->device(1, [['id' => 'orbles', 'build' => 31, 'state' => 'installed']]);
        $this->tick('orbles', [1], false);
        $this->assertSame([], $this->device(1)['remove']);
        $this->assertDatabaseCount('own_game_devices', 0);
        $this->tick('orbles', [1]);
        $this->assertSame(['orbles' => 31], $this->wants(1));
    }

    public function test_platform_en_status(): void
    {
        $this->server(['orbles' => [31], 'retrocrisis99' => ['1w']]);
        $this->tick('retrocrisis99', [3]);
        $id = OwnGame::where('key', 'retrocrisis99')->value('id');
        $this->admin('POST', "/{$id}/release", ['build' => 1]);
        $this->assertSame(['retrocrisis99' => 1], $this->wants(3, 'windows'));

        $this->device(3, [['id' => 'retrocrisis99', 'build' => null, 'state' => 'downloading', 'progress' => 40]], 'windows');
        $json = $this->admin('GET', '')->assertOk()->json();
        $this->assertSame(['Lightgun', 'Lounge', 'Test-pc'], array_column($json['devices'], 'name'));
        $this->assertTrue($json['server']['online']);
        $this->assertSame([false, true, true], array_column($json['games'][0]['devices'], 'possible'));
        $crisis = $json['games'][1]['devices'][0];
        $this->assertSame([true, true, 1, 'downloading', 40], [$crisis['possible'], $crisis['wanted'], $crisis['target_build'], $crisis['state'], $crisis['progress']]);
    }

    public function test_server_hoort_wat_moet_blijven_staan(): void
    {
        $this->server(['orbles' => [30, 31, 32, 33, 34]]);
        $this->manual();
        $this->tick('orbles', [1, 2]);
        $id = OwnGame::value('id');
        $this->admin('POST', "/{$id}/release", ['build' => 31]);
        $this->device(2, [['id' => 'orbles', 'build' => 30, 'state' => 'installed']]);
        $this->assertSame([30, 31, 34], $this->server(['orbles' => [30, 31, 32, 33, 34]])->json('keep.orbles'));
        $this->assertSame('{}', json_encode(json_decode($this->server([], 2)->getContent())->keep));
    }

    public function test_enkel_de_eigen_zaak(): void
    {
        $this->server(['orbles' => [31]]);
        $id = OwnGame::value('id');
        $this->admin('GET', '', [], 2)->assertOk()->assertJsonCount(0, 'games');
        $this->admin('PUT', "/{$id}/devices/4", ['wanted' => true], 2)->assertNotFound();
        $this->admin('PUT', "/{$id}/devices/4", ['wanted' => true])->assertNotFound();
        $this->admin('PUT', '/test-devices/4', ['test' => true])->assertNotFound();
        $this->admin('PUT', '/test-devices/2', ['test' => true])->assertOk();
        $this->withToken('fout')->postJson('/api/arcade/v1/own-games', [])->assertUnauthorized();
        $this->withToken('fout')->postJson('/api/device/v1/own-games', [])->assertUnauthorized();
        $this->withToken('server1')->postJson('/api/arcade/v1/own-games', ['base_urls' => ['ftp://x'], 'games' => []])->assertUnprocessable();
    }
}
