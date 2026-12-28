<?php

namespace App\Http\Controllers\Api\Arcade;

use App\Domain\Games\OwnGames;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/arcade/v1/own-games — spellen-sync op de server in de zaak meldt welke eigen spellen klaarstaan. */
class ArcadeOwnGamesController extends Controller
{
    public function __invoke(Request $request, OwnGames $ownGames): JsonResponse
    {
        $data = $request->validate([
            'source.version'                     => ['nullable', 'string', 'max:20'],
            'base_urls'                          => ['required', 'array', 'min:1', 'max:5'],
            'base_urls.*'                        => ['string', 'max:255', 'regex:#^https?://[^\s]+$#'],
            'disk'                               => ['nullable', 'array:free,total'],
            'disk.*'                             => ['integer', 'min:0'],
            'games'                              => ['present', 'array', 'max:200'],
            'games.*.id'                         => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{0,39}$/'],
            'games.*.name'                       => ['required', 'string', 'max:80'],
            'games.*.note'                       => ['nullable', 'string', 'max:300'],
            'games.*.error'                      => ['nullable', 'boolean'],
            'games.*.versions'                   => ['present', 'array', 'max:100'],
            'games.*.versions.*.build'           => ['required', 'integer', 'min:1', 'max:999999999'],
            'games.*.versions.*.platform'        => ['required', 'in:linux,windows'],
            'games.*.versions.*.size'            => ['required', 'integer', 'min:0'],
            'games.*.versions.*.manifest_sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ]);

        return response()->json([
            'ok'   => true,
            'keep' => (object) $ownGames->reportServer($request->attributes->get('arcade_source'), $data),
        ]);
    }
}
