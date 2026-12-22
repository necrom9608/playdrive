<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tweede grens (in watt): daarboven geeft de frontdesk een alarm met geluid, omdat de stroom dan
 * dreigt uit te vallen. Bestaande meters krijgen 15 kW (waarschuwing) en 16 kW (alarm); een grens
 * die al ingevuld was blijft staan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('energy_meters', 'alarm_above_w')) {
            return;
        }

        Schema::table('energy_meters', function (Blueprint $table) {
            $table->unsignedInteger('alarm_above_w')->nullable()->after('warn_above_w');
        });

        DB::table('energy_meters')->whereNull('warn_above_w')->update(['warn_above_w' => 15000]);
        DB::table('energy_meters')->where('warn_above_w', '<', 16000)->update(['alarm_above_w' => 16000]);
    }

    public function down(): void
    {
        Schema::table('energy_meters', function (Blueprint $table) {
            $table->dropColumn('alarm_above_w');
        });
    }
};
