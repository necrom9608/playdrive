<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verplichte afsluit-checklist bij "Zaal sluiten".
 *
 * - closing_checklist_items:  de punten, per tenant beheerbaar in de backoffice (volgorde, actief).
 * - closing_checklists:       één afsluitronde per avond (business_date), wie begon / afrondde + opmerking.
 * - closing_checklist_checks: per ronde een kopie van de punten, met wie elk punt afvinkte en wanneer.
 *
 * Kassa: Api\Frontdesk\ClosingChecklistController · backoffice: Api\Backoffice\ClosingChecklistController.
 */
return new class extends Migration
{
    private const DEFAULT_ITEMS = [
        'Afwas gedaan',
        'Popcornmachine uitgekuist',
        'Lichten uit, ook boven',
        'Verwarming uit',
        'Schuifdeur afgesloten',
        'Alarm opgezet',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('closing_checklist_items')) {
            Schema::create('closing_checklist_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('label', 150);
                $table->string('description', 255)->nullable();   // korte uitleg onder het punt
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });

            // Startpunten voor elke bestaande zaak.
            $now = now();
            foreach (DB::table('tenants')->pluck('id') as $tenantId) {
                foreach (self::DEFAULT_ITEMS as $i => $label) {
                    DB::table('closing_checklist_items')->insert([
                        'tenant_id'  => $tenantId,
                        'label'      => $label,
                        'is_active'  => true,
                        'sort_order' => $i + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (! Schema::hasTable('closing_checklists')) {
            Schema::create('closing_checklists', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->date('business_date');                     // de avond (na middernacht telt nog als de vorige dag)
                $table->unsignedBigInteger('started_by')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->unsignedBigInteger('completed_by')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'business_date']);
            });
        }

        if (! Schema::hasTable('closing_checklist_checks')) {
            Schema::create('closing_checklist_checks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('closing_checklist_id')->index();
                $table->unsignedBigInteger('item_id')->nullable();  // bron, mag later verdwijnen
                $table->string('label', 150);                        // kopie: wat er die avond gevraagd werd
                $table->string('description', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->unsignedBigInteger('checked_by')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('closing_checklist_checks');
        Schema::dropIfExists('closing_checklists');
        Schema::dropIfExists('closing_checklist_items');
    }
};
