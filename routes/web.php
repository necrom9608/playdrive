<?php

use Illuminate\Support\Facades\Route;

// Telefoonweergave om de mobiele apps in de browser te testen: /_devframe/member, /_devframe/staff
// Ook live beschikbaar: het is enkel een kader rond de gewone app (geen data, noindex).
Route::get('/_devframe/{app?}', function (string $app = 'member') {
    $apps = [
        'member' => ['label' => 'Member app', 'path' => '/member#/mijn'],
        'staff'  => ['label' => 'Staff app',  'path' => '/staff'],
    ];

    return response()
        ->view('devframe.phone', ['apps' => $apps, 'app' => $app])
        ->header('X-Robots-Tag', 'noindex, nofollow');
})->whereIn('app', ['member', 'staff'])->name('devframe');

// PWA manifest routes met correcte Content-Type header
Route::get('/staff.webmanifest', function () {
    return response()->file(public_path('staff.webmanifest'), [
        'Content-Type' => 'application/manifest+json',
    ]);
});

require base_path('routes/frontdesk-api.php');
require base_path('routes/backoffice-api.php');
require base_path('routes/staff-api.php');
require base_path('routes/display-api.php');

Route::prefix('frontdesk')->group(base_path('routes/frontdesk.php'));
Route::prefix('backoffice')->group(base_path('routes/backoffice.php'));
Route::prefix('kiosk')->group(base_path('routes/kiosk.php'));
Route::prefix('client')->group(base_path('routes/client.php'));
Route::prefix('staff')->group(base_path('routes/staff.php'));
Route::prefix('display')->group(base_path('routes/display.php'));

require base_path('routes/admin.php');
require base_path('routes/portal.php');

// QR-code op een speelplek (arcadekast, LAN-PC, ...) — vóór de website catch-all
Route::get('/s/{code}', [\App\Http\Controllers\Website\SetupLandingController::class, 'show'])
    ->where('code', '[a-z0-9]{4,12}')
    ->middleware('throttle:60,1')
    ->name('setup.show');

// QR-code van een spel (ORBLES, ...) dat een pc wil koppelen → bevestigen in de member app — vóór de website catch-all
Route::get('/koppel/{code?}', function (?string $code = null) {
    return redirect('/member#/koppel' . ($code ? '/' . strtoupper($code) : ''));
})->where('code', '[A-Za-z0-9\-]{4,12}')->middleware('throttle:60,1');

// Aankoopborderel: de verkoper (particulier) vult in en ondertekent — vóór de website catch-all
$purchaseToken = '[A-Za-z0-9]{32,64}';
Route::get('/borderel/{token}', [\App\Http\Controllers\Website\PurchaseSignController::class, 'show'])
    ->where('token', $purchaseToken)
    ->middleware('throttle:purchase-sign-view')
    ->name('purchase.sign');
Route::post('/borderel/{token}', [\App\Http\Controllers\Website\PurchaseSignController::class, 'submit'])
    ->where('token', $purchaseToken)
    ->middleware('throttle:purchase-sign-submit');
Route::get('/borderel/{token}/pdf', [\App\Http\Controllers\Website\PurchaseSignController::class, 'pdf'])
    ->where('token', $purchaseToken)
    ->middleware('throttle:purchase-sign-files');
Route::get('/borderel/{token}/photos/{index}', [\App\Http\Controllers\Website\PurchaseSignController::class, 'photo'])
    ->where('token', $purchaseToken)
    ->whereNumber('index')
    ->middleware('throttle:purchase-sign-files');

// Banners van games/speelplekken (Frontdesk → Zaal); ?v=<hash> wisselt bij een nieuw beeld.
Route::get('/media/banners/{kind}/{id}', [\App\Http\Controllers\Website\BannerMediaController::class, 'show'])
    ->whereIn('kind', ['game', 'setup'])
    ->whereNumber('id')
    ->middleware('throttle:venue-banners');
// Logo en achtergrond van een tabletgame (Frontdesk → Tablets, staff-app)
Route::get('/media/tablet-games/{id}/{slot}', [\App\Http\Controllers\Website\BannerMediaController::class, 'tabletGame'])
    ->whereNumber('id')
    ->whereIn('slot', ['logo', 'background'])
    ->middleware('throttle:venue-banners');

// Afmeldlink uit de mail "je #1 is overgenomen" (ondertekende URL, geen login nodig) — vóór de website catch-all
Route::get('/arcade/meldingen-uit/{account}', function (\App\Models\Account $account) {
    $account->forceFill(['arcade_notify_mail' => false])->save();

    return response(view('emails.arcade-unsubscribed', ['account' => $account]));
})->whereNumber('account')->middleware(['signed', 'throttle:20,1'])->name('arcade.mail.off');

// Website — catch-all op / — moet als laatste staan
Route::group([], base_path('routes/website.php'));
