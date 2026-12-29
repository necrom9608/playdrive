<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tablets uitzetten vanuit PlayDrive (frontdesk → Tablets, staff-app, Zaal sluiten).
 * tablet_off_at: uitgezet sinds, null = aan. Vervangt tablet_closed_at (enkel gedimd na Zaal sluiten); die
 * waarden vervallen, zodat geen tablet na de update vanzelf uitgaat.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('tablet_closed_at', 'tablet_off_at');
    }

    public function down(): void
    {
        $this->rename('tablet_off_at', 'tablet_closed_at');
    }

    private function rename(string $from, string $to): void
    {
        if (Schema::hasColumn('venue_devices', $from) && ! Schema::hasColumn('venue_devices', $to)) {
            Schema::table('venue_devices', fn (Blueprint $table) => $table->renameColumn($from, $to));
            DB::table('venue_devices')->whereNotNull($to)->update([$to => null]);
        }
    }
};
