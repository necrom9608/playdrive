<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Grens (in watt) waarboven de frontdesk een waarschuwing toont; leeg = geen waarschuwing. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('energy_meters', 'warn_above_w')) {
            Schema::table('energy_meters', function (Blueprint $table) {
                $table->unsignedInteger('warn_above_w')->nullable()->after('host');
            });
        }
    }

    public function down(): void
    {
        Schema::table('energy_meters', function (Blueprint $table) {
            $table->dropColumn('warn_above_w');
        });
    }
};
