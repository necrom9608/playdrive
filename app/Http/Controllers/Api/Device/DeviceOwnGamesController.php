<?php

namespace App\Http\Controllers\Api\Device;

use App\Domain\Games\OwnGames;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/device/v1/own-games — Playscope meldt welke eigen spellen erop staan en hoe het loopt.
 *
 * Antwoord: { base_urls, install: [{ id, name, build, size, manifest_sha256 }], remove: [id] }
 *   manifest: <base_url>/<id>/<build>/<platform>/spel.json, bestanden in .../files/<pad>
 * Wat in geen van beide lijsten staat, laat Playscope zoals het is.
 */
class DeviceOwnGamesController extends Controller
{
    public function __invoke(Request $request, OwnGames $ownGames): JsonResponse
    {
        $data = $request->validate([
            'platform'         => ['required', 'in:linux,windows'],
            'disk'             => ['nullable', 'array:free,total'],
            'disk.*'           => ['integer', 'min:0'],
            'ports_open'       => ['nullable', 'boolean'],
            'games'            => ['present', 'array', 'max:200'],
            'games.*.id'       => ['required', 'string', 'max:40'],
            'games.*.build'    => ['nullable', 'integer', 'min:1'],
            'games.*.state'    => ['nullable', Rule::in(OwnGames::DEVICE_STATES)],
            'games.*.progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            'games.*.message'  => ['nullable', 'string', 'max:300'],
        ]);

        return response()->json(['ok' => true, ...$ownGames->reportDevice($request->attributes->get('venue_device'), $data)]);
    }
}
