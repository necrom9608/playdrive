<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gesloten uitzonderingen krijgen een keuze: privéboeking nog mogelijk
 * (zoals een gewone sluitingsdag) of volledig gesloten (bv. verbouwing).
 * Bestaande uitzonderingen blijven zoals ze waren (privé mogelijk),
 * behalve de verbouwing van Game-Inn van 4 t.e.m. 28 januari 2027.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opening_exceptions', function (Blueprint $table) {
            $table->boolean('allow_private')->default(true)->after('is_open');
        });

        $tenantId = DB::table('tenants')->where('slug', 'game-inn')->value('id');

        if ($tenantId) {
            DB::table('opening_exceptions')
                ->where('tenant_id', $tenantId)
                ->where('is_open', false)
                ->whereBetween('date', ['2027-01-04', '2027-01-28'])
                ->update(['allow_private' => false]);
        }
    }

    public function down(): void
    {
        Schema::table('opening_exceptions', function (Blueprint $table) {
            $table->dropColumn('allow_private');
        });
    }
};
