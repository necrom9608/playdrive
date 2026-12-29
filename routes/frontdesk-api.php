<?php

use App\Http\Controllers\Api\Display\DeviceController as DisplayDeviceController;
use App\Http\Controllers\Api\Frontdesk\AgendaController;
use App\Http\Controllers\Api\Frontdesk\AuthController;
use App\Http\Controllers\Api\Frontdesk\CatalogController;
use App\Http\Controllers\Api\Frontdesk\ClosingChecklistController;
use App\Http\Controllers\Api\Frontdesk\EnergyMeterController;
use App\Http\Controllers\Api\Frontdesk\FamilyController;
use App\Http\Controllers\Api\Frontdesk\FloorController;
use App\Http\Controllers\Api\Frontdesk\FloorPowerController;
use App\Http\Controllers\Api\Frontdesk\FormOptionsController;
use App\Http\Controllers\Api\Frontdesk\GiftVoucherController;
use App\Http\Controllers\Api\Frontdesk\LocationSearchController;
use App\Http\Controllers\Api\Display\MemberRegistrationController;
use App\Http\Controllers\Api\Frontdesk\MemberController;
use App\Http\Controllers\Api\Frontdesk\MemberInviteController;
use App\Http\Controllers\Api\Frontdesk\NewRegistrationController;
use App\Http\Controllers\Api\Frontdesk\OrderController;
use App\Http\Controllers\Api\Frontdesk\OrderInvoiceController;
use App\Http\Controllers\Api\Frontdesk\PhysicalCardController;
use App\Http\Controllers\Api\Frontdesk\PricingController;
use App\Http\Controllers\Api\Frontdesk\RegistrationController;
use App\Http\Controllers\Api\Frontdesk\SalesController;
use App\Http\Controllers\Api\Frontdesk\StaffAttendanceController;
use App\Http\Controllers\Api\Frontdesk\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/display')->group(function () {
    Route::post('/bootstrap', [DisplayDeviceController::class, 'bootstrap']);
    Route::get('/state', [DisplayDeviceController::class, 'state']);
    Route::post('/members', [MemberRegistrationController::class, 'store']);
});

Route::prefix('api/frontdesk')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/login-card', [AuthController::class, 'loginWithCard']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::post('/pricing/evaluate', [PricingController::class, 'evaluate']);

    Route::middleware('frontdesk.auth')->group(function () {
        Route::get('/form-options', FormOptionsController::class);
        Route::get('/locations/search', LocationSearchController::class);

        Route::get('/catalog/product-categories', [CatalogController::class, 'categories']);
        Route::get('/catalog/products', [CatalogController::class, 'products']);

        Route::get('/registrations', [RegistrationController::class, 'index']);
        Route::post('/registrations', [RegistrationController::class, 'store']);
        Route::put('/registrations/{registration}', [RegistrationController::class, 'update']);

        Route::post('/registrations/{registration}/check-in', [RegistrationController::class, 'checkIn']);
        Route::post('/registrations/{registration}/check-out', [RegistrationController::class, 'checkOut']);
        Route::post('/registrations/{registration}/cancel', [RegistrationController::class, 'cancel']);
        Route::post('/registrations/{registration}/no-show', [RegistrationController::class, 'noShow']);
        Route::post('/registrations/{registration}/early-stops', [RegistrationController::class, 'storeEarlyStop']);
        Route::delete('/registrations/{registration}/early-stops/{earlyStop}', [RegistrationController::class, 'destroyEarlyStop']);
        Route::delete('/registrations/{registration}', [RegistrationController::class, 'destroy']);

        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders/items', [OrderController::class, 'addItem']);
        Route::patch('/orders/{order}/items/{item}', [OrderController::class, 'updateItem']);
        Route::delete('/orders/{order}/items/{item}', [OrderController::class, 'deleteItem']);
        Route::post('/orders/checkout', [OrderController::class, 'checkout']);
        Route::post('/orders/{order}/split-checkout', [OrderController::class, 'splitCheckout']);
        Route::get('/orders/{order}/receipt', [OrderController::class, 'receipt']);
        Route::post('/orders/{order}/send-receipt', [OrderController::class, 'sendReceipt']);
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
        Route::post('/orders/{order}/refund', [OrderController::class, 'refund']);
        Route::post('/orders/{order}/invoice', [OrderInvoiceController::class, 'store']);
        Route::put('/orders/{order}/invoice', [OrderInvoiceController::class, 'details']);
        Route::get('/vat-lookup', [OrderInvoiceController::class, 'vatLookup'])->middleware('throttle:30,1');
        Route::post('/orders/{order}/invoice/retry', [OrderInvoiceController::class, 'retry']);
        Route::post('/orders/{order}/invoice/reminder', [OrderInvoiceController::class, 'reminder'])->middleware('throttle:10,1');
        Route::post('/orders/{order}/invoice/sync', [OrderInvoiceController::class, 'sync'])->middleware('throttle:30,1');

        Route::post('/vouchers/validate', [GiftVoucherController::class, 'validateForPos']);
        Route::get('/vouchers', [GiftVoucherController::class, 'index']);
        Route::post('/vouchers', [GiftVoucherController::class, 'store']);
        Route::put('/vouchers/{voucher}', [GiftVoucherController::class, 'update']);


        Route::post('/display/sync', [DisplayDeviceController::class, 'sync']);

        Route::get('/sales', [SalesController::class, 'index']);
        Route::get('/agenda', AgendaController::class);

        Route::get('/members', [MemberController::class, 'index']);
        Route::get('/members/subscriber-lookup', [MemberController::class, 'subscriberLookup']);
        Route::post('/members/attendance/toggle', [MemberController::class, 'toggleAttendance']);
        Route::put('/members/{tenantMembership}', [MemberController::class, 'update']);
        Route::post('/members/{tenantMembership}/renew', [MemberController::class, 'renew']);
        Route::post('/members/{tenantMembership}/invite', MemberInviteController::class);

        Route::get('/members/{tenantMembership}/family', [FamilyController::class, 'show']);
        Route::post('/members/{tenantMembership}/family/members', [FamilyController::class, 'storeMember']);
        Route::delete('/members/{tenantMembership}/family/members/{member}', [FamilyController::class, 'destroyMember']);

        Route::get('/new-registrations', [NewRegistrationController::class, 'index']);
        Route::post('/new-registrations/activate', [NewRegistrationController::class, 'activate']);
        Route::post('/new-registrations/{tenantMembership}/seen', [NewRegistrationController::class, 'seen']);

        Route::get('/tasks', [TaskController::class, 'index']);
        Route::post('/tasks', [TaskController::class, 'store']);
        Route::put('/tasks/{task}', [TaskController::class, 'update']);

        Route::get('/staff-attendance', [StaffAttendanceController::class, 'index']);
        Route::post('/staff-attendance/scan', [StaffAttendanceController::class, 'scan']);

        // Zaal: live overzicht en bediening van de speelplekken (inrichten = backoffice)
        Route::get('/floor', [FloorController::class, 'index']);
        Route::get('/floor/devices/{venueDevice}/games', [FloorController::class, 'games']);
        Route::post('/floor/devices/{venueDevice}/commands', [FloorController::class, 'command']);
        Route::get('/floor/commands/{venueDeviceCommand}', [FloorController::class, 'commandStatus']);
        Route::post('/floor/setups/{setup}/status', [FloorController::class, 'setStatus']);
        Route::post('/floor/groups/{deviceGroup}/switch', [FloorController::class, 'groupSwitch']);
        Route::post('/floor/groups/{deviceGroup}/pause', [FloorController::class, 'groupPause']);
        Route::get('/floor/tablets', [FloorController::class, 'tablets']);
        Route::post('/floor/tablets/launch', [FloorController::class, 'launchTablets']);
        Route::post('/floor/tablets/display', [FloorController::class, 'displayTablets']);
        Route::post('/floor/tablets/commands', [FloorController::class, 'commandTablets']);
        Route::post('/floor/tablets/close', [FloorController::class, 'closeTablets']);
        Route::post('/floor/shutdown-pcs', [FloorController::class, 'shutdownPcs']);

        // Zaal sluiten: verplichte afsluit-checklist
        Route::post('/closing-checklist/open', [ClosingChecklistController::class, 'open']);
        Route::post('/closing-checklist/{closingChecklist}/checks/{check}', [ClosingChecklistController::class, 'check']);
        Route::post('/closing-checklist/{closingChecklist}/complete', [ClosingChecklistController::class, 'complete']);

        // Zaal: slimme stekkers (DIRIGERA, via de kassa-app in het lokale netwerk)
        Route::get('/floor/power', [FloorPowerController::class, 'index']);
        Route::post('/floor/power/hubs/{powerHub}/token', [FloorPowerController::class, 'storeToken']);
        Route::post('/floor/power/hubs/{powerHub}/sync', [FloorPowerController::class, 'sync']);

        // Energiemeter (HomeWizard P1): deze kassa de meter laten uitlezen
        Route::get('/energy/meter', [EnergyMeterController::class, 'show']);
        Route::post('/energy/meter/claim', [EnergyMeterController::class, 'claim']);
    });
});
