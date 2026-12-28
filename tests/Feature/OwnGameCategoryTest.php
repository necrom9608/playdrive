<?php

namespace Tests\Feature;

use App\Domain\Games\GameCatalog;
use App\Models\Game;
use App\Models\GameCategory;
use App\Models\VenueDevice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Eigen spellen komen vanzelf in de categorie "Playmix".
 *   php artisan test --filter=OwnGameCategoryTest
 */
class OwnGameCategoryTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_12_28_200000_put_own_games_in_playmix_category.php';

    private GameCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        foreach (['2026_10_29_100000_create_setups_and_venue_devices_tables', '2026_11_02_100000_create_games_tables'] as $name) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$name}.php", '--force' => true]);
        }
        $this->catalog = app(GameCatalog::class);
    }

    private function device(int $tenantId = 1): VenueDevice
    {
        return VenueDevice::create(['tenant_id' => $tenantId, 'type' => 'playscope', 'name' => "Pc {$tenantId}", 'platform' => 'linux',
            'token_hash' => VenueDevice::hashSecret(uniqid()), 'is_active' => true]);
    }

    public function test_nieuw_eigen_spel_komt_in_playmix_en_steam_niet(): void
    {
        GameCategory::create(['tenant_id' => 1, 'name' => 'Racing', 'sort_order' => 4]);
        $device = $this->device();
        $this->catalog->report($device, 'playmix', [['id' => 'orbles', 'name' => 'ORBLES'], ['id' => 'tubegames', 'name' => 'TubeGames']]);
        $this->catalog->report($device, 'teknoparrot', [['id' => 'x', 'name' => 'Racer']]);

        $payload = $this->catalog->payload($device->fresh());
        $this->assertSame(['Playmix'], collect($payload['categories'])->pluck('name')->all());
        $this->assertSame(5, $payload['categories'][0]['sort_order']);
        $id = $payload['categories'][0]['id'];
        $this->assertSame(['orbles' => [$id], 'tubegames' => [$id], 'x' => []],
            collect($payload['games'])->mapWithKeys(fn ($g) => [$g['id'] => $g['categories']->all()])->sortKeys()->all());
    }

    public function test_eigen_keuze_blijft_en_bestaande_categorie_wordt_gebruikt(): void
    {
        $mine = GameCategory::create(['tenant_id' => 1, 'name' => 'PLAYMIX ', 'sort_order' => 1]);
        GameCategory::create(['tenant_id' => 2, 'name' => 'Playmix', 'sort_order' => 1]);
        $device = $this->device();
        $this->catalog->report($device, 'playmix', [['id' => 'orbles', 'name' => 'ORBLES']]);
        $game = Game::where('external_id', 'orbles')->firstOrFail();
        $this->assertSame([$mine->id], $game->categories()->pluck('game_categories.id')->all());

        $game->categories()->sync([]);   // zelf uit de categorie gehaald
        $this->catalog->report($device, 'playmix', [['id' => 'orbles', 'name' => 'ORBLES']]);
        $this->assertSame(0, $game->categories()->count());
        $this->assertSame(2, GameCategory::count());
    }

    public function test_migratie_neemt_bestaande_spellen_mee(): void
    {
        $party = GameCategory::create(['tenant_id' => 1, 'name' => 'Party', 'sort_order' => 1]);
        $tube = Game::create(['tenant_id' => 1, 'source' => 'playmix', 'external_id' => 'tubegames', 'name' => 'TubeGames']);
        $tube->categories()->attach($party);
        $steam = Game::create(['tenant_id' => 1, 'source' => 'steam', 'external_id' => '1', 'name' => 'Steamgame']);

        Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]);

        $this->assertSame(['Party', 'Playmix'], $tube->categories()->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(0, $steam->categories()->count());
    }
}
