<?php

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Setups\TabletBoard;
use App\Http\Controllers\Controller;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tablets op een game zetten met de staff-app. De QR-sticker op een tablet wijst naar /staff/tablets/<id>.
 * Voor alle medewerkers, zoals de frontdesk (Zaal); inrichten blijft in de backoffice.
 */
class StaffTabletController extends Controller
{
    public function index(CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        return response()->json(TabletBoard::payload($currentTenant->id()));
    }

    public function launch(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $launched = TabletBoard::launch($request, $currentTenant->id(), $request->attributes->get('staff_user')?->id);

        return response()->json(['launched' => $launched, ...TabletBoard::payload($currentTenant->id())]);
    }

    /** Helderheid (en volume) van de gekozen tablets. */
    public function display(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        TabletBoard::display($request, $currentTenant->id(), $request->attributes->get('staff_user')?->id);

        return response()->json(TabletBoard::payload($currentTenant->id()));
    }

    /** Tablets uit- of aanzetten. */
    public function power(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $count = TabletBoard::power($request, $currentTenant->id(), $request->attributes->get('staff_user')?->id);

        return response()->json(['count' => $count, ...TabletBoard::payload($currentTenant->id())]);
    }
}
