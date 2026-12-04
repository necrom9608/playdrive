<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Playscope Tablet (type "tablet"): Android-tablet in kioskmodus die één webpagina toont.
 *
 * - start_url: welke pagina (rol) de tablet toont, bv. de controller van een game.
 *              Null = het wachtscherm van de app. Gaat mee met de heartbeat (settings).
 * - telemetry: wat de tablet meestuurt met de heartbeat:
 *              { battery: 0-100, charging: bool, wifi_rssi: dBm }
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venue_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('venue_devices', 'start_url')) {
                $table->string('start_url', 1000)->nullable()->after('idle_minutes');
            }
            if (! Schema::hasColumn('venue_devices', 'telemetry')) {
                $table->json('telemetry')->nullable()->after('checks');
            }
        });
    }

    public function down(): void
    {
        Schema::table('venue_devices', function (Blueprint $table) {
            foreach (['start_url', 'telemetry'] as $column) {
                if (Schema::hasColumn('venue_devices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
