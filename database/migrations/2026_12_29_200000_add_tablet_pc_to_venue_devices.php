<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bij welke pc speelt een tablet mee, en welke game staat erop? (zie App\Domain\Setups\TabletBoard)
 *
 * - tablet_pc_id:     Playscope-pc waar de tablet nu bij hoort (tablets wisselen van plek)
 * - tablet_game_id:   game uit tablet_games die erop gezet is
 * - tablet_played_at: laatst dat die pc de game speelde; stopt ze, dan gaat de tablet terug naar het wachtscherm
 */
return new class extends Migration
{
    private const COLUMNS = ['tablet_pc_id', 'tablet_game_id', 'tablet_played_at'];

    public function up(): void
    {
        Schema::table('venue_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('venue_devices', 'tablet_pc_id')) {
                $table->unsignedBigInteger('tablet_pc_id')->nullable()->index();
            }
            if (! Schema::hasColumn('venue_devices', 'tablet_game_id')) {
                $table->unsignedBigInteger('tablet_game_id')->nullable();
            }
            if (! Schema::hasColumn('venue_devices', 'tablet_played_at')) {
                $table->timestamp('tablet_played_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('venue_devices', function (Blueprint $table) {
            if (Schema::hasColumn('venue_devices', 'tablet_pc_id')) {
                $table->dropIndex(['tablet_pc_id']);
            }
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn('venue_devices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
