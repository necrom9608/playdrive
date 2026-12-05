<?php

use App\Http\Controllers\Api\Member\MemberArcadeController;
use App\Http\Controllers\Api\Member\MemberAuthController;
use App\Http\Controllers\Api\Member\MemberGameController;
use App\Http\Controllers\Api\Member\MemberProfileController;
use App\Http\Controllers\Api\Member\MemberReservationController;
use App\Http\Controllers\Api\Member\MemberVenueController;
use Illuminate\Support\Facades\Route;

Route::prefix('member-api/v1')->group(function () {

    // Publieke endpoints — geen authenticatie vereist
    Route::post('/auth/register',        [MemberAuthController::class, 'register']);
    Route::post('/auth/login',           [MemberAuthController::class, 'login']);
    Route::post('/auth/forgot-password', [MemberAuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password',  [MemberAuthController::class, 'resetPassword']);

    // Venue discovery — publiek
    Route::get('/venues/discover',       [MemberVenueController::class, 'discover']);
    Route::get('/venues/{slug}',         [MemberVenueController::class, 'show']);

    // Beveiligde endpoints — Sanctum token vereist
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me',                        [MemberAuthController::class, 'me']);
        Route::post('/auth/logout',                   [MemberAuthController::class, 'logout']);

        Route::put('/profile',                        [MemberProfileController::class, 'update']);

        Route::get('/venues',                         [MemberVenueController::class, 'index']);
        Route::post('/venues/{slug}/join',            [MemberVenueController::class, 'join']);
        Route::get('/venues/{slug}/membership',       [MemberVenueController::class, 'membership']);

        Route::get('/reservations',                   [MemberReservationController::class, 'index']);
        Route::get('/reservations/{id}',              [MemberReservationController::class, 'show']);
        Route::patch('/reservations/{id}',            [MemberReservationController::class, 'update']);
        Route::post('/reservations/{id}/cancel',      [MemberReservationController::class, 'cancel']);

        // Arcade-scores (Asphyxia) — ?venue=slug
        Route::get('/arcade',                         [MemberArcadeController::class, 'summary']);
        Route::get('/arcade/scores',                  [MemberArcadeController::class, 'scores']);
        Route::get('/arcade/plays',                   [MemberArcadeController::class, 'plays']);
        Route::get('/arcade/ranking',                 [MemberArcadeController::class, 'ranking']);
        Route::post('/arcade/link',                   [MemberArcadeController::class, 'link'])->middleware('throttle:5,1');
        Route::delete('/arcade/players/{id}',         [MemberArcadeController::class, 'unlink'])->whereNumber('id');
        Route::post('/arcade/dethrones/seen',         [MemberArcadeController::class, 'dethronesSeen']);

        // Spellen (ORBLES, ...): pc koppelen met de code van het scherm, je pc's, vouchers
        Route::get('/games',                          [MemberGameController::class, 'index']);
        Route::get('/games/link/{code}',              [MemberGameController::class, 'showLink']);
        Route::post('/games/link/{code}/confirm',     [MemberGameController::class, 'confirm'])->middleware('throttle:game-member');
        Route::post('/games/link/{code}/cancel',      [MemberGameController::class, 'cancel']);
        Route::delete('/games/installs/{id}',         [MemberGameController::class, 'unlinkInstall'])->whereNumber('id');
        Route::post('/games/vouchers/redeem',         [MemberGameController::class, 'redeem'])->middleware('throttle:game-voucher');
    });
});
