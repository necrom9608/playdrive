<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eigen spellen (TubeGames, ORBLES, ...) op de toestellen van een venue. Zie App\Domain\Games\OwnGames.
 *
 * - own_games:        spellen die de server in de zaak (spellen-sync) kent; released_build = vrijgegeven
 *                     voor alle toestellen (het testtoestel krijgt altijd de nieuwste)
 * - own_game_builds:  versies per platform; available = staat nu op de server, rejected_at = teruggedraaid
 * - own_game_devices: aangevinkt per toestel (wanted), en wat het toestel erover meldt
 * - arcade_sources.own_games / venue_devices.own_games: laatste melding (adressen, schijf, poorten)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('own_games')) {
            Schema::create('own_games', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('key', 40);                          // zelfde als games.external_id (bron playmix)
                $table->string('name', 80);
                $table->unsignedInteger('released_build')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->string('note', 300)->nullable();            // van de server: "build 3 wordt opgehaald"
                $table->boolean('note_error')->default(false);
                $table->timestamps();

                $table->unique(['tenant_id', 'key']);
            });
        }

        if (! Schema::hasTable('own_game_builds')) {
            Schema::create('own_game_builds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('own_game_id')->constrained('own_games')->cascadeOnDelete();
                $table->unsignedInteger('build');
                $table->string('platform', 10);                     // linux | windows
                $table->unsignedBigInteger('size')->default(0);
                $table->char('manifest_sha256', 64);
                $table->boolean('available')->default(true);
                $table->timestamp('rejected_at')->nullable();
                $table->timestamps();

                $table->unique(['own_game_id', 'build', 'platform']);
            });
        }

        if (! Schema::hasTable('own_game_devices')) {
            Schema::create('own_game_devices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('own_game_id')->constrained('own_games')->cascadeOnDelete();
                $table->foreignId('venue_device_id')->constrained('venue_devices')->cascadeOnDelete();
                $table->boolean('wanted')->default(true);
                $table->unsignedInteger('installed_build')->nullable();
                $table->string('state', 20)->nullable();            // waiting | downloading | installing | installed | removing | error
                $table->unsignedTinyInteger('progress')->nullable();
                $table->string('message', 300)->nullable();
                $table->timestamps();

                $table->unique(['own_game_id', 'venue_device_id']);
            });
        }

        if (! Schema::hasColumn('arcade_sources', 'own_games')) {
            Schema::table('arcade_sources', function (Blueprint $table) {
                $table->json('own_games')->nullable();              // { base_urls, disk, version }
                $table->timestamp('own_games_at')->nullable();
            });
        }

        if (! Schema::hasColumn('venue_devices', 'own_games')) {
            Schema::table('venue_devices', function (Blueprint $table) {
                $table->boolean('own_games_test')->default(false);  // krijgt nieuwe versies als eerste
                $table->json('own_games')->nullable();              // { disk, ports_open }
                $table->timestamp('own_games_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('own_game_devices');
        Schema::dropIfExists('own_game_builds');
        Schema::dropIfExists('own_games');
        Schema::table('arcade_sources', fn (Blueprint $table) => $table->dropColumn(['own_games', 'own_games_at']));
        Schema::table('venue_devices', fn (Blueprint $table) => $table->dropColumn(['own_games_test', 'own_games', 'own_games_at']));
    }
};
