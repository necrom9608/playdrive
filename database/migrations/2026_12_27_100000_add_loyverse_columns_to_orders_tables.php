<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolommen voor de historische verkopen uit Loyverse (playdrive:import-loyverse).
 * De oorspronkelijke migraties van april 2026 zijn uit de repo verdwenen; voeg enkel toe wat ontbreekt.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addMissing('orders', ['source' => 32, 'source_reference' => 191]);
        $this->addMissing('order_items', [
            'source' => 32,
            'source_reference' => 191,
            'legacy_category' => 100,
            'legacy_article_number' => 100,
        ]);

        // Restituties hebben een negatief aantal.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            && str_contains(strtolower(Schema::getColumnType('order_items', 'quantity', true)), 'unsigned')) {
            Schema::table('order_items', fn (Blueprint $table) => $table->integer('quantity')->default(1)->change());
        }
    }

    public function down(): void
    {
        // Enkel de twee kolommen die uitsluitend voor deze import dienen.
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['legacy_category', 'legacy_article_number']));
    }

    /** @param array<string, int> $columns naam => lengte */
    private function addMissing(string $tableName, array $columns): void
    {
        $missing = array_diff_key($columns, array_flip(Schema::getColumnListing($tableName)));

        if ($missing) {
            Schema::table($tableName, function (Blueprint $table) use ($missing) {
                foreach ($missing as $name => $length) {
                    $table->string($name, $length)->nullable();
                }
            });
        }
    }
};
