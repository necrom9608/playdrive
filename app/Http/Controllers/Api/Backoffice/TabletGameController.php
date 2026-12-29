<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Setups\TabletBoard;
use App\Http\Controllers\Controller;
use App\Models\TabletGame;
use App\Models\VenueDevice;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Games voor de Playscope-tablets en "alle tablets tegelijk" (Speelplekken → Toestellen → Tablets).
 *
 *   GET    /tablet-games            games + tablets + Playscope-pc's van de venue
 *   POST   /tablet-games            game toevoegen   { name, url, orientation, default_room }
 *   PUT    /tablet-games/{id}       game wijzigen
 *   DELETE /tablet-games/{id}       game verwijderen
 *   POST   /tablet-games/launch     { game_id (null = wachtscherm), room, device_ids[], pc_id }
 */
class TabletGameController extends Controller
{
    public function index(CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        return response()->json([
            'games'   => $this->games($currentTenant),
            'tablets' => VenueDevice::query()
                ->where('tenant_id', $currentTenant->id())
                ->where('type', 'tablet')
                ->orderBy('name')
                ->get()
                ->map(fn (VenueDevice $d) => $d->toPublicArray())
                ->values(),
            'pcs'     => TabletBoard::pcs($currentTenant->id())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        $data = $this->validated($request);

        $game = TabletGame::create($data + [
            'tenant_id' => $currentTenant->id(),
            'sort'      => (int) TabletGame::where('tenant_id', $currentTenant->id())->max('sort') + 10,
        ]);

        return response()->json($game->toPublicArray(), 201);
    }

    public function update(Request $request, CurrentTenant $currentTenant, TabletGame $tabletGame): JsonResponse
    {
        $this->authorizeTenant($currentTenant, $tabletGame);
        $tabletGame->update($this->validated($request));

        return response()->json($tabletGame->toPublicArray());
    }

    public function destroy(CurrentTenant $currentTenant, TabletGame $tabletGame): JsonResponse
    {
        $this->authorizeTenant($currentTenant, $tabletGame);
        $tabletGame->delete();

        return response()->json(['ok' => true]);
    }

    public function launch(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        $launched = TabletBoard::launch($request, $currentTenant->id(), $request->user()?->id);

        return response()->json([
            'launched' => $launched,
            'games'    => $this->games($currentTenant),
        ]);
    }

    private function games(CurrentTenant $currentTenant)
    {
        return TabletGame::query()
            ->where('tenant_id', $currentTenant->id())
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->map(fn (TabletGame $g) => $g->toPublicArray())
            ->values();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:80'],
            'url'          => ['required', 'string', 'max:1000', 'regex:/^https?:\/\/\S+$/i'],
            'orientation'  => ['sometimes', Rule::in(TabletGame::ORIENTATIONS)],
            'default_room' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9]*$/'],
        ], [
            'url.regex'          => 'Geef een volledige http(s)-url in, eventueel met {room}, {seat} of {device}.',
            'default_room.regex' => 'De kamercode bestaat enkel uit letters en cijfers.',
        ]);
        $data['default_room'] = isset($data['default_room']) && trim($data['default_room']) !== ''
            ? strtoupper(trim($data['default_room']))
            : null;

        return $data;
    }

    private function authorizeTenant(CurrentTenant $currentTenant, TabletGame $game): void
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');
        abort_unless((int) $game->tenant_id === (int) $currentTenant->id(), 404);
    }
}
