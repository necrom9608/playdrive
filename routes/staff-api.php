<?php

use App\Http\Controllers\Api\Staff\AgendaController;
use App\Http\Controllers\Api\Staff\AttendanceController;
use App\Http\Controllers\Api\Staff\AuthController;
use App\Http\Controllers\Api\Staff\DashboardController;
use App\Http\Controllers\Api\Staff\LeaveController;
use App\Http\Controllers\Api\Staff\ProfileController;
use App\Http\Controllers\Api\Staff\RosterController;
use App\Http\Controllers\Api\Staff\StaffDeviceController;
use App\Http\Controllers\Api\Staff\StaffReservationInboxController;
use App\Http\Controllers\Api\Staff\StaffTabletController;
use App\Http\Controllers\Api\Staff\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/staff')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::middleware('staff.auth')->group(function () {
        Route::get('/dashboard', DashboardController::class);
        Route::post('/attendance/toggle', [AttendanceController::class, 'toggle']);
        Route::get('/agenda', AgendaController::class);
        Route::get('/roster', [RosterController::class, 'index']);
        Route::get('/leave', [LeaveController::class, 'index']);
        Route::post('/leave', [LeaveController::class, 'store']);
        Route::delete('/leave/{leave}', [LeaveController::class, 'destroy']);
        Route::get('/tasks', [TaskController::class, 'index']);
        Route::put('/tasks/{task}', [TaskController::class, 'update']);
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::put('/profile', [ProfileController::class, 'update']);

        // Reservatie inbox — enkel admins
        Route::get('/reservation-inbox',              [StaffReservationInboxController::class, 'index']);
        Route::post('/reservation-inbox/{id}/confirm', [StaffReservationInboxController::class, 'confirm']);
        Route::post('/reservation-inbox/{id}/reject',  [StaffReservationInboxController::class, 'reject']);
        Route::delete('/reservation-inbox/{id}',       [StaffReservationInboxController::class, 'destroy']);

        // Tablets op een game zetten (QR-sticker op de tablet scannen) — alle medewerkers
        Route::get('/tablets', [StaffTabletController::class, 'index']);
        Route::post('/tablets/launch', [StaffTabletController::class, 'launch']);
        Route::post('/tablets/display', [StaffTabletController::class, 'display']);
        Route::post('/tablets/power', [StaffTabletController::class, 'power']);

        // Toestellen koppelen (QR-code op Playscope/kiosk scannen) — enkel admins
        Route::get('/devices/setups', [StaffDeviceController::class, 'setups']);
        Route::get('/devices/pairing/{code}', [StaffDeviceController::class, 'lookup'])->middleware('throttle:staff-pairing');
        Route::post('/devices/claim', [StaffDeviceController::class, 'claim'])->middleware('throttle:staff-pairing');
    });
});
