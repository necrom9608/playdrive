<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Games voor de Playscope-tablets (per venue): naam + url-sjabloon, zodat je in de backoffice
 * enkel nog een game kiest (Speelplekken → Toestellen → Tablets). Zie App\Domain\Setups\TabletLaunch.
 *
 *   url:          https://orbles.playmix.be/{room}?wait   ({room}, {seat}, {device}, {device_id})
 *   default_room: laatst gebruikte / vaste kamercode (bv. GAME), ingevuld in het venster
 *
 * Elke bestaande venue krijgt ORBLES erbij.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tablet_games')) {
            Schema::create('tablet_games', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name', 80);
                $table->string('url', 1000);
                $table->string('default_room', 12)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('tenants') && DB::table('tablet_games')->count() === 0) {
            $now = now();
            DB::table('tablet_games')->insert(
                DB::table('tenants')->pluck('id')->map(fn ($id) => [
                    'tenant_id'    => $id,
                    'name'         => 'ORBLES',
                    'url'          => 'https://orbles.playmix.be/{room}?wait',
                    'default_room' => null,
                    'sort'         => 10,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ])->all()
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tablet_games');
    }
};
