<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TubeGames krijgt in de zaak altijd kamer GAME, zoals ORBLES (default_room, al ingevuld in de drie apps).
 *
 * De pc vraagt die kamer vanzelf als Playscope het spel start (TUBEGAMES/online/relay/src/vast.rs). Er is er maar één:
 * komt er een tweede zaak bij, dan heeft die een eigen vaste code nodig.
 */
return new class extends Migration
{
    private const URL = 'https://tubegames.playmix.be/%';

    public function up(): void
    {
        DB::table('tablet_games')->where('url', 'like', self::URL)->update(['default_room' => 'GAME']);
    }

    public function down(): void
    {
        DB::table('tablet_games')->where('url', 'like', self::URL)->update(['default_room' => null]);
    }
};
