<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Frontdesk → Tablets: helderheid en volume per tablet, en een logo en achtergrond per game.
 *
 * - tablet_brightness: 5–100 %, null = nog nooit ingesteld (de tablet houdt zijn eigen stand)
 * - tablet_volume:     0–100 %, null = nog nooit ingesteld
 * - tablet_auto_dim:   vanzelf dimmen op het wachtscherm
 * - tablet_closed_at:  zaal gesloten; het wachtscherm blijft een nacht lang bijna donker
 * - logo_path / background_path: opgeladen bestand, of een volledig adres (TubeGames: van de eigen site)
 */
return new class extends Migration
{
    private const DEVICE = ['tablet_brightness', 'tablet_volume', 'tablet_auto_dim', 'tablet_closed_at'];
    private const GAME = ['logo_path', 'background_path'];

    public function up(): void
    {
        Schema::table('venue_devices', function (Blueprint $table) {
            foreach (['tablet_brightness', 'tablet_volume'] as $column) {
                if (! Schema::hasColumn('venue_devices', $column)) {
                    $table->unsignedTinyInteger($column)->nullable();
                }
            }
            if (! Schema::hasColumn('venue_devices', 'tablet_auto_dim')) {
                $table->boolean('tablet_auto_dim')->default(false);
            }
            if (! Schema::hasColumn('venue_devices', 'tablet_closed_at')) {
                $table->timestamp('tablet_closed_at')->nullable();
            }
        });

        Schema::table('tablet_games', function (Blueprint $table) {
            foreach (self::GAME as $column) {
                if (! Schema::hasColumn('tablet_games', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });

        foreach (['logo_path' => 'img/logo.webp', 'background_path' => 'img/living.webp'] as $column => $file) {
            DB::table('tablet_games')->whereNull($column)->where('url', 'like', 'https://tubegames.playmix.be/%')
                ->update([$column => "https://tubegames.playmix.be/{$file}"]);
        }
    }

    public function down(): void
    {
        foreach (['venue_devices' => self::DEVICE, 'tablet_games' => self::GAME] as $name => $columns) {
            $present = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($name, $c)));
            if ($present) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn($present));
            }
        }
    }
};
