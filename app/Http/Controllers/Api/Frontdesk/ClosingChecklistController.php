<?php

namespace App\Http\Controllers\Api\Frontdesk;

use App\Domain\Closing\ClosingChecklistService;
use App\Http\Controllers\Controller;
use App\Models\ClosingChecklist;
use App\Models\ClosingChecklistCheck;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Frontdesk → Zaal sluiten: verplichte afsluit-checklist.
 *
 *   POST /closing-checklist/open                          lopende ronde van vanavond (of nieuwe)
 *   POST /closing-checklist/{run}/checks/{check}          {checked}  één punt (af)vinken door de ingelogde medewerker
 *   POST /closing-checklist/{run}/complete                {notes?}   afronden (alle punten moeten afgevinkt zijn)
 */
class ClosingChecklistController extends Controller
{
    public function open(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        $run = ClosingChecklistService::open((int) $currentTenant->id(), $this->userId($request));

        return response()->json($run->toPublicArray());
    }

    public function check(Request $request, CurrentTenant $currentTenant, ClosingChecklist $closingChecklist, ClosingChecklistCheck $check): JsonResponse
    {
        $this->authorizeRun($currentTenant, $closingChecklist);
        abort_unless((int) $check->closing_checklist_id === (int) $closingChecklist->id, 404);
        abort_if($closingChecklist->isCompleted(), 422, 'Deze afsluitronde is al afgerond.');

        $data = $request->validate(['checked' => ['required', 'boolean']]);

        ClosingChecklistService::setChecked($check, (bool) $data['checked'], $this->userId($request));

        return response()->json($closingChecklist->fresh()->toPublicArray());
    }

    public function complete(Request $request, CurrentTenant $currentTenant, ClosingChecklist $closingChecklist): JsonResponse
    {
        $this->authorizeRun($currentTenant, $closingChecklist);

        if (! $closingChecklist->isCompleted()) {
            $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
            ClosingChecklistService::complete($closingChecklist, $this->userId($request), $data['notes'] ?? null);
        }

        return response()->json($closingChecklist->fresh()->toPublicArray());
    }

    private function authorizeRun(CurrentTenant $currentTenant, ClosingChecklist $run): void
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        abort_unless((int) $run->tenant_id === (int) $currentTenant->id(), 404);
    }

    private function userId(Request $request): ?int
    {
        $user = $request->attributes->get('frontdesk_user');

        return $user?->id ? (int) $user->id : null;
    }
}
