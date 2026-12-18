<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uurrooster fase 2: slot-tijden relatief aan de openingsuren.
 *
 *  - start_anchor / end_anchor : 'fixed' (starts_at/ends_at zoals ingevuld) |
 *                                'open' (openingstijd van die dag) | 'close' (sluitingstijd).
 *  - start_offset / end_offset : minuten t.o.v. het anker (bv. -30 = half uur vóór opening).
 *
 * starts_at/ends_at blijven verplicht: ze gelden als terugval wanneer een dag geen
 * openingsuren heeft (of gesloten is) en voor bestaande slots (anchor 'fixed').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roster_slots', function (Blueprint $table) {
            $table->string('start_anchor', 10)->default('fixed')->after('ends_at');
            $table->smallInteger('start_offset')->default(0)->after('start_anchor');
            $table->string('end_anchor', 10)->default('fixed')->after('start_offset');
            $table->smallInteger('end_offset')->default(0)->after('end_anchor');
        });
    }

    public function down(): void
    {
        Schema::table('roster_slots', function (Blueprint $table) {
            $table->dropColumn(['start_anchor', 'start_offset', 'end_anchor', 'end_offset']);
        });
    }
};
