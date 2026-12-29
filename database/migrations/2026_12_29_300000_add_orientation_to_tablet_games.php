<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schermstand van de tablets per game: 'landscape' (liggend, zoals altijd) of 'portrait' (staand).
 * TubeGames is gemaakt voor telefoons en komt dus staand. Het wachtscherm blijft liggend.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tablet_games', 'orientation')) {
            return;
        }
        Schema::table('tablet_games', function (Blueprint $table) {
            $table->string('orientation', 10)->default('landscape')->after('url');
        });
        DB::table('tablet_games')->where('url', 'like', 'https://tubegames.playmix.be/%')->update(['orientation' => 'portrait']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('tablet_games', 'orientation')) {
            Schema::table('tablet_games', fn (Blueprint $table) => $table->dropColumn('orientation'));
        }
    }
};
