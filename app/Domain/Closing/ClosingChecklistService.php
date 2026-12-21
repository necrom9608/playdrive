<?php

namespace App\Domain\Closing;

use App\Models\ClosingChecklist;
use App\Models\ClosingChecklistCheck;
use App\Models\ClosingChecklistItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Afsluit-checklist: een ronde openen bij "Zaal sluiten", punten afvinken, afronden.
 * Een avond loopt tot 06:00 (Belgische tijd): afsluiten na middernacht telt nog voor de vorige dag.
 */
class ClosingChecklistService
{
    public const TIMEZONE = 'Europe/Brussels';
    public const DAY_ROLLOVER_HOUR = 6;

    /** Na een afgeronde ronde hoeft de checklist zo lang niet opnieuw (bv. stroom-sequentie herstarten). */
    public const REUSE_COMPLETED_MINUTES = 30;

    public static function businessDate(?Carbon $at = null): string
    {
        return ($at ?? now())->copy()->setTimezone(self::TIMEZONE)->subHours(self::DAY_ROLLOVER_HOUR)->toDateString();
    }

    /**
     * Lopende ronde van vanavond, of een net afgeronde, of een nieuwe (met een kopie van de actieve punten).
     */
    public static function open(int $tenantId, ?int $userId): ClosingChecklist
    {
        $date = self::businessDate();

        $latest = ClosingChecklist::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('business_date', $date)
            ->orderByDesc('id')
            ->first();

        if ($latest && ! $latest->isCompleted()) {
            return $latest;
        }
        if ($latest && $latest->completed_at->gt(now()->subMinutes(self::REUSE_COMPLETED_MINUTES))) {
            return $latest;
        }

        return DB::transaction(function () use ($tenantId, $userId, $date) {
            $run = ClosingChecklist::create([
                'tenant_id'     => $tenantId,
                'business_date' => $date,
                'started_by'    => $userId,
                'started_at'    => now(),
            ]);

            $items = ClosingChecklistItem::query()
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            foreach ($items->values() as $i => $item) {
                ClosingChecklistCheck::create([
                    'closing_checklist_id' => $run->id,
                    'item_id'              => $item->id,
                    'label'                => $item->label,
                    'description'          => $item->description,
                    'sort_order'           => $i + 1,
                ]);
            }

            return $run;
        });
    }

    public static function setChecked(ClosingChecklistCheck $check, bool $checked, ?int $userId): void
    {
        $check->update([
            'checked_by' => $checked ? $userId : null,
            'checked_at' => $checked ? now() : null,
        ]);
    }

    /** Afronden kan pas als elk punt apart afgevinkt is. */
    public static function complete(ClosingChecklist $run, ?int $userId, ?string $notes): void
    {
        $open = $run->checks()->whereNull('checked_at')->count();
        abort_if($open > 0, 422, $open === 1 ? 'Er staat nog 1 punt open.' : "Er staan nog {$open} punten open.");

        $run->update([
            'completed_by' => $userId,
            'completed_at' => now(),
            'notes'        => filled($notes) ? trim($notes) : null,
        ]);
    }

    /** Standaardpunten toevoegen (enkel de ontbrekende). */
    public static function addDefaults(int $tenantId): void
    {
        $existing = ClosingChecklistItem::query()->where('tenant_id', $tenantId)->pluck('label')
            ->map(fn ($l) => mb_strtolower(trim($l)))->all();
        $max = (int) ClosingChecklistItem::query()->where('tenant_id', $tenantId)->max('sort_order');

        foreach (ClosingChecklistItem::DEFAULT_ITEMS as $label) {
            if (in_array(mb_strtolower($label), $existing, true)) {
                continue;
            }
            ClosingChecklistItem::create([
                'tenant_id'  => $tenantId,
                'label'      => $label,
                'is_active'  => true,
                'sort_order' => ++$max,
            ]);
        }
    }
}
