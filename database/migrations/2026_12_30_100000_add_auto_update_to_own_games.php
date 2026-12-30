<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Eigen spellen: nieuwe versies gaan vanzelf naar alle aangevinkte toestellen, tenzij het spel vastgezet is. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('own_games', 'auto_update')) {
            Schema::table('own_games', fn (Blueprint $table) => $table->boolean('auto_update')->default(true));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('own_games', 'auto_update')) {
            Schema::table('own_games', fn (Blueprint $table) => $table->dropColumn('auto_update'));
        }
    }
};
