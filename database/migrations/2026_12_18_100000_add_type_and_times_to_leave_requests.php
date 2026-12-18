<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verlof v2 (fase 1 roosterverbeteringen).
 *
 *  - type       : afwezigheidscode (zelfde codes als staff_absence_days: V, KV, Z, ...).
 *  - start_time / end_time : optioneel deel van de dag (bv. halve dag). Leeg = hele dag.
 *                 Geldt voor elke dag in de periode.
 *  - source     : 'staff' (aangevraagd in de staff-app) | 'backoffice' (zelf ingevoerd).
 *  - created_by : backoffice-gebruiker die het verlof invoerde.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('type', 10)->default('V')->after('end_date');
            $table->time('start_time')->nullable()->after('type');
            $table->time('end_time')->nullable()->after('start_time');
            $table->string('source', 20)->default('staff')->after('status');
            $table->unsignedBigInteger('created_by')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn(['type', 'start_time', 'end_time', 'source', 'created_by']);
        });
    }
};
