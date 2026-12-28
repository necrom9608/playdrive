<?php

use App\Domain\Games\GameCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigen spellen die al in de catalogus stonden (TubeGames) ook in de categorie "Playmix" zetten.
 * Nieuwe eigen spellen komen er vanzelf in (GameCatalog::report). Andere categorieën blijven staan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('games')->where('source', 'playmix')->get(['id', 'tenant_id'])
            ->groupBy('tenant_id')
            ->each(fn ($games, $tenantId) => app(GameCatalog::class)->ownCategory((int) $tenantId)
                ->games()->syncWithoutDetaching($games->pluck('id')->all()));
    }

    public function down(): void
    {
        // De categorie kan intussen aangepast zijn: laten staan.
    }
};
