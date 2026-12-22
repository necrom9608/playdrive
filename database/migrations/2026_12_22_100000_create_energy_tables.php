<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Energiemeter (HomeWizard P1) per venue.
 *
 * - energy_meters:   één meter per venue (IP-adres) en welke kassa hem uitleest. De meter is enkel in
 *                    het lokale netwerk bereikbaar; de kassa-app (Tauri) leest hem op de achtergrond
 *                    uit en stuurt de metingen door met een eigen token (enkel de hash wordt bewaard).
 * - energy_readings: één meting per minuut: vermogen en de meterstanden van stroom en gas.
 *
 * Backoffice: Api\Backoffice\EnergyController · kassa: Api\Frontdesk\EnergyMeterController ·
 * metingen: Api\Energy\EnergyIngestController.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('energy_meters')) {
            Schema::create('energy_meters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->string('host', 255);                      // IP of hostnaam in het lokale netwerk
                $table->string('token_hash', 64)->nullable()->unique();
                $table->string('reader_name', 100)->nullable();   // kassa die de meter uitleest
                $table->timestamp('claimed_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();    // laatste contact met de kassa-app
                $table->string('last_error', 255)->nullable();    // meter onbereikbaar volgens de kassa
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('energy_readings')) {
            Schema::create('energy_readings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('energy_meter_id')->constrained('energy_meters')->cascadeOnDelete();
                $table->dateTime('measured_at');                  // UTC, afgerond op de minuut
                $table->date('local_date');                       // kalenderdag in Belgische tijd
                $table->integer('power_w')->nullable();           // negatief = teruglevering
                $table->decimal('import_kwh', 12, 3)->nullable(); // meterstand afname
                $table->decimal('export_kwh', 12, 3)->nullable(); // meterstand injectie
                $table->decimal('gas_m3', 12, 3)->nullable();     // meterstand gas
                $table->dateTime('gas_at')->nullable();           // UTC; gas komt trager binnen dan stroom

                $table->unique(['energy_meter_id', 'measured_at']);
                $table->index(['energy_meter_id', 'local_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('energy_readings');
        Schema::dropIfExists('energy_meters');
    }
};
