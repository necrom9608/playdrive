<?php

namespace App\Http\Controllers\Api\Public;

use App\Domain\Setups\TabletRelease;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Playscope-tablet-app installeren en bijwerken (publiek: de APK bevat geen geheimen;
 * koppelen met een venue gebeurt daarna met een code).
 *
 *   GET /api/playscope-tablet/latest.json        actieve versie, version_code, checksum, grootte
 *   GET /api/playscope-tablet/latest.apk         de actieve APK (scripts/provision.ps1)
 *   GET /api/playscope-tablet/download/{versie}  een bewaarde versie
 */
class TabletReleaseController extends Controller
{
    public function latest(): JsonResponse
    {
        $current = TabletRelease::current();
        abort_unless($current && TabletRelease::file($current['version']), 404, 'Nog geen release van de tablet-app.');

        return response()->json(TabletRelease::publicArray($current))->header('Cache-Control', 'no-store');
    }

    public function latestApk(): BinaryFileResponse|RedirectResponse
    {
        $current = TabletRelease::current();
        abort_unless($current, 404, 'Nog geen release van de tablet-app.');

        return $this->download($current['version']);
    }

    public function download(string $version): BinaryFileResponse|RedirectResponse
    {
        $file = TabletRelease::file($version);
        abort_unless($file, 404, 'Deze versie van de tablet-app bestaat niet (meer).');

        if ($url = TabletRelease::staticUrl($version)) {
            return redirect()->away($url, 302, ['Cache-Control' => 'no-store']);
        }

        return response()->download($file, TabletRelease::fileName($version), [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }
}
