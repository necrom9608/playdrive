<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Games\OwnGames;
use App\Http\Controllers\Controller;
use App\Models\OwnGame;
use App\Models\VenueDevice;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Speelplekken → Eigen spellen. Elke actie antwoordt met het volledige overzicht.
 *
 *   GET  /own-games                              server, toestellen, spellen met versies en status
 *   PUT  /own-games/{ownGame}/devices/{device}   { wanted }  aanvinken of (na bevestiging) verwijderen
 *   PUT  /own-games/{ownGame}/auto-update        { auto }    nieuwe versies vanzelf naar alle toestellen
 *   PUT  /own-games/test-devices/{device}        { test }    krijgt nieuwe versies als eerste (zonder auto)
 *   POST /own-games/{ownGame}/release            { build }   naar alle toestellen
 *   POST /own-games/{ownGame}/rollback           { build }   terug naar deze oudere versie
 *   POST /own-games/{ownGame}/restore            { build }   teruggedraaide versie toch weer gebruiken
 */
class OwnGameController extends Controller
{
    public function __construct(private readonly OwnGames $ownGames)
    {
    }

    public function index(CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        return response()->json($this->ownGames->overview($currentTenant->id()));
    }

    public function setDevice(Request $request, CurrentTenant $currentTenant, OwnGame $ownGame, VenueDevice $venueDevice): JsonResponse
    {
        $this->check($currentTenant, $ownGame);
        $this->check($currentTenant, $venueDevice);
        $data = $request->validate(['wanted' => ['required', 'boolean']]);
        abort_unless($venueDevice->type === 'playscope', 422, 'Enkel op een Playscope-pc.');
        $this->ownGames->setWanted($ownGame, $venueDevice, (bool) $data['wanted']);

        return $this->index($currentTenant);
    }

    public function setAutoUpdate(Request $request, CurrentTenant $currentTenant, OwnGame $ownGame): JsonResponse
    {
        $this->check($currentTenant, $ownGame);
        $data = $request->validate(['auto' => ['required', 'boolean']]);
        $this->ownGames->setAutoUpdate($ownGame, (bool) $data['auto']);

        return $this->index($currentTenant);
    }

    public function setTestDevice(Request $request, CurrentTenant $currentTenant, VenueDevice $venueDevice): JsonResponse
    {
        $this->check($currentTenant, $venueDevice);
        $data = $request->validate(['test' => ['required', 'boolean']]);
        $this->ownGames->setTestDevice($venueDevice, (bool) $data['test']);

        return $this->index($currentTenant);
    }

    public function release(Request $request, CurrentTenant $currentTenant, OwnGame $ownGame): JsonResponse
    {
        return $this->build($request, $currentTenant, $ownGame, 'release');
    }

    public function rollback(Request $request, CurrentTenant $currentTenant, OwnGame $ownGame): JsonResponse
    {
        return $this->build($request, $currentTenant, $ownGame, 'rollback');
    }

    public function restore(Request $request, CurrentTenant $currentTenant, OwnGame $ownGame): JsonResponse
    {
        return $this->build($request, $currentTenant, $ownGame, 'restore');
    }

    private function build(Request $request, CurrentTenant $currentTenant, OwnGame $ownGame, string $action): JsonResponse
    {
        $this->check($currentTenant, $ownGame);
        $data = $request->validate(['build' => ['required', 'integer', 'min:1']]);
        $this->ownGames->{$action}($ownGame, (int) $data['build']);

        return $this->index($currentTenant);
    }

    private function check(CurrentTenant $currentTenant, OwnGame|VenueDevice $model): void
    {
        abort_unless($currentTenant->exists() && (int) $model->tenant_id === $currentTenant->id(), 404);
    }
}
