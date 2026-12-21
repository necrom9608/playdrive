<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Closing\ClosingChecklistService;
use App\Http\Controllers\Controller;
use App\Models\ClosingChecklist;
use App\Models\ClosingChecklistItem;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Backoffice → Afsluiten: punten van de afsluit-checklist beheren en het overzicht per avond.
 *
 *   GET    /closing-checklist/items               alle punten (ook inactieve)
 *   POST   /closing-checklist/items               {label, description?, is_active?}
 *   PUT    /closing-checklist/items/{item}        {label, description?, is_active?}
 *   DELETE /closing-checklist/items/{item}
 *   POST   /closing-checklist/items/reorder       {items: [{id}, ...]}
 *   POST   /closing-checklist/items/defaults      ontbrekende standaardpunten toevoegen
 *   GET    /closing-checklist/runs?from=&to=      afsluitrondes per avond (standaard laatste 30 dagen)
 */
class ClosingChecklistController extends Controller
{
    public function items(CurrentTenant $currentTenant): JsonResponse
    {
        return response()->json($this->itemList($currentTenant));
    }

    public function storeItem(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404);
        $data = $this->validateItem($request);

        $max = (int) ClosingChecklistItem::query()->where('tenant_id', $currentTenant->id())->max('sort_order');

        $item = ClosingChecklistItem::create([
            'tenant_id'   => $currentTenant->id(),
            'label'       => trim($data['label']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'is_active'   => (bool) ($data['is_active'] ?? true),
            'sort_order'  => $max + 1,
        ]);

        return response()->json($item->toPublicArray(), 201);
    }

    public function updateItem(Request $request, CurrentTenant $currentTenant, ClosingChecklistItem $item): JsonResponse
    {
        $this->authorizeItem($currentTenant, $item);
        $data = $this->validateItem($request);

        $item->update([
            'label'       => trim($data['label']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'is_active'   => (bool) ($data['is_active'] ?? $item->is_active),
        ]);

        return response()->json($item->toPublicArray());
    }

    public function destroyItem(CurrentTenant $currentTenant, ClosingChecklistItem $item): JsonResponse
    {
        $this->authorizeItem($currentTenant, $item);

        // Oude afsluitrondes houden hun eigen kopie van het punt; die blijven dus volledig.
        $item->delete();

        return response()->json(['success' => true]);
    }

    public function reorder(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $data = $request->validate([
            'items'      => ['required', 'array'],
            'items.*.id' => ['required', 'integer'],
        ]);

        foreach (array_values($data['items']) as $index => $row) {
            ClosingChecklistItem::query()
                ->where('tenant_id', $currentTenant->id())
                ->where('id', $row['id'])
                ->update(['sort_order' => $index + 1]);
        }

        return response()->json($this->itemList($currentTenant));
    }

    public function defaults(CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404);
        ClosingChecklistService::addDefaults((int) $currentTenant->id());

        return response()->json($this->itemList($currentTenant));
    }

    public function runs(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date'],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to']) : Carbon::parse(ClosingChecklistService::businessDate());
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subDays(30);

        $runs = ClosingChecklist::query()
            ->where('tenant_id', $currentTenant->id())
            ->whereDate('business_date', '>=', $from->toDateString())
            ->whereDate('business_date', '<=', $to->toDateString())
            ->with(['checks.checkedBy', 'startedBy', 'completedBy'])
            ->orderByDesc('business_date')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'from' => $from->toDateString(),
            'to'   => $to->toDateString(),
            'runs' => $runs->map(fn (ClosingChecklist $r) => $r->toPublicArray())->values(),
        ]);
    }

    private function itemList(CurrentTenant $currentTenant): array
    {
        return ClosingChecklistItem::query()
            ->where('tenant_id', $currentTenant->id())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ClosingChecklistItem $i) => $i->toPublicArray())
            ->values()
            ->all();
    }

    private function validateItem(Request $request): array
    {
        return $request->validate([
            'label'       => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active'   => ['nullable', 'boolean'],
        ]);
    }

    private function authorizeItem(CurrentTenant $currentTenant, ClosingChecklistItem $item): void
    {
        abort_unless($currentTenant->exists(), 404);
        abort_unless((int) $item->tenant_id === (int) $currentTenant->id(), 404);
    }
}
