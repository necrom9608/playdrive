<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TubeGames onder "Tablets bedienen", met een vaste kamer per pc.
 *
 * rooms: { "<id van de Playscope-pc>": "KWTR" }. Null = game zonder keuze van een pc (zoals ORBLES).
 * De pc zelf houdt zijn code door in TubeGames op de werkbon "Vaste kamercode" aan te zetten.
 */
return new class extends Migration
{
    private const URL = 'https://tubegames.playmix.be/{room}?wait';

    public function up(): void
    {
        if (! Schema::hasColumn('tablet_games', 'rooms')) {
            Schema::table('tablet_games', function (Blueprint $table) {
                $table->json('rooms')->nullable()->after('default_room');
            });
        }

        $done = DB::table('tablet_games')->where('url', self::URL)->pluck('tenant_id')->all();
        foreach (DB::table('tenants')->whereNotIn('id', $done)->pluck('id') as $id) {
            DB::table('tablet_games')->insert([
                'tenant_id'  => $id,
                'name'       => 'TubeGames',
                'url'        => self::URL,
                'rooms'      => '{}',
                'sort'       => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('tablet_games')->where('url', self::URL)->delete();
        if (Schema::hasColumn('tablet_games', 'rooms')) {
            Schema::table('tablet_games', fn (Blueprint $table) => $table->dropColumn('rooms'));
        }
    }
};
