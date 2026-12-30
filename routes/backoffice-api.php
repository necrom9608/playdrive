<?php

use App\Http\Controllers\Api\Backoffice\AuthController;
use App\Http\Controllers\Api\Backoffice\BadgeTemplateController;
use App\Http\Controllers\Api\Backoffice\BookingFormConfigController;
use App\Http\Controllers\Api\Backoffice\CateringOptionController;
use App\Http\Controllers\Api\Backoffice\CateringOptionProductController;
use App\Http\Controllers\Api\Backoffice\ClosingChecklistController;
use App\Http\Controllers\Api\Backoffice\EnergyController;
use App\Http\Controllers\Api\Backoffice\EmailTemplateController as BackofficeEmailTemplateController;
use App\Http\Controllers\Api\Backoffice\ImageProxyController;
use App\Http\Controllers\Api\Backoffice\MailLogController;
use App\Http\Controllers\Api\Backoffice\OpeningHoursController;
use App\Http\Controllers\Api\Backoffice\OptionController;
use App\Http\Controllers\Api\Backoffice\OwnGameController;
use App\Http\Controllers\Api\Backoffice\PhysicalCardController;
use App\Http\Controllers\Api\Backoffice\PricingEngineController;
use App\Http\Controllers\Api\Backoffice\ProductCategoryController;
use App\Http\Controllers\Api\Backoffice\ProductController;
use App\Http\Controllers\Api\Backoffice\StaffAttendanceManagementController;
use App\Http\Controllers\Api\Backoffice\StaffController;
use App\Http\Controllers\Api\Backoffice\StaffPayrollController;
use App\Http\Controllers\Api\Backoffice\RosterController;
use App\Http\Controllers\Api\Backoffice\RosterLeaveController;
use App\Http\Controllers\Api\Backoffice\RosterRoleController;
use App\Http\Controllers\Api\Backoffice\DeviceGroupController;
use App\Http\Controllers\Api\Backoffice\PowerController;
use App\Http\Controllers\Api\Backoffice\SetupController;
use App\Http\Controllers\Api\Backoffice\TabletGameController;
use App\Http\Controllers\Api\Backoffice\VenueDeviceCommandController;
use App\Http\Controllers\Api\Backoffice\VenueDeviceController;
use App\Http\Controllers\Api\Backoffice\GameController;
use App\Http\Controllers\Api\Backoffice\BannerController;
use App\Http\Controllers\Api\Backoffice\AnalyticsController;
use App\Http\Controllers\Api\Backoffice\DayTotalsController;
use App\Http\Controllers\Api\Backoffice\DisplaySkinController;
use App\Http\Controllers\Api\Backoffice\AccountingExportController;
use App\Http\Controllers\Api\Backoffice\MailAssistantController;
use App\Http\Controllers\Api\Backoffice\PrivatePurchaseController;
use App\Http\Controllers\Api\Backoffice\TenantSettingsController;
use App\Http\Controllers\Api\Backoffice\VoucherTemplateController;
use App\Http\Controllers\Api\Backoffice\VisitsPerHourController;
use App\Http\Controllers\Api\Backoffice\WebsiteVisitsController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/backoffice')->group(function () {
    // Image proxy: laad externe storage-afbeeldingen via de eigen server om CORS/mixed-content te omzeilen
    Route::get('/image-proxy', [ImageProxyController::class, 'proxy']);

    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::middleware('backoffice.auth')->group(function () {
        Route::get('/product-categories', [ProductCategoryController::class, 'index']);
        Route::post('/product-categories', [ProductCategoryController::class, 'store']);
        Route::put('/product-categories/{productCategory}', [ProductCategoryController::class, 'update']);
        Route::post('/product-categories/reorder', [ProductCategoryController::class, 'reorder']);
        Route::delete('/product-categories/{productCategory}', [ProductCategoryController::class, 'destroy']);

        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::post('/products/reorder', [ProductController::class, 'reorder']);
        Route::delete('/products/{product}', [ProductController::class, 'destroy']);

        Route::get('/options/{type}', [OptionController::class, 'index']);
        Route::post('/options/{type}', [OptionController::class, 'store']);
        Route::put('/options/{type}/{item}', [OptionController::class, 'update']);
        Route::post('/options/{type}/reorder', [OptionController::class, 'reorder']);
        Route::delete('/options/{type}/{item}', [OptionController::class, 'destroy']);

        Route::get('/pricing-engine', [PricingEngineController::class, 'overview']);
        Route::post('/pricing-engine/profiles', [PricingEngineController::class, 'storeProfile']);
        Route::put('/pricing-engine/profiles/{profile}', [PricingEngineController::class, 'updateProfile']);
        Route::delete('/pricing-engine/profiles/{profile}', [PricingEngineController::class, 'deleteProfile']);
        Route::post('/pricing-engine/profiles/reorder', [PricingEngineController::class, 'reorderProfiles']);

        Route::post('/pricing-engine/profiles/{profile}/rules', [PricingEngineController::class, 'storeRule']);
        Route::post('/pricing-engine/profiles/{profile}/rules/reorder', [PricingEngineController::class, 'reorderRules']);
        Route::put('/pricing-engine/rules/{rule}', [PricingEngineController::class, 'updateRule']);
        Route::delete('/pricing-engine/rules/{rule}', [PricingEngineController::class, 'deleteRule']);

        // Afsluit-checklist: punten beheren + overzicht per avond
        Route::get('/closing-checklist/items', [ClosingChecklistController::class, 'items']);
        Route::post('/closing-checklist/items', [ClosingChecklistController::class, 'storeItem']);
        Route::post('/closing-checklist/items/reorder', [ClosingChecklistController::class, 'reorder']);
        Route::post('/closing-checklist/items/defaults', [ClosingChecklistController::class, 'defaults']);
        Route::put('/closing-checklist/items/{item}', [ClosingChecklistController::class, 'updateItem']);
        Route::delete('/closing-checklist/items/{item}', [ClosingChecklistController::class, 'destroyItem']);
        Route::get('/closing-checklist/runs', [ClosingChecklistController::class, 'runs']);

        // Energie: verbruik van stroom en gas (HomeWizard P1, uitgelezen door de kassa-app)
        Route::get('/energy', [EnergyController::class, 'show']);
        Route::put('/energy/meter', [EnergyController::class, 'updateMeter']);
        Route::delete('/energy/meter/reader', [EnergyController::class, 'releaseReader']);
        Route::get('/energy/day', [EnergyController::class, 'day']);
        Route::get('/energy/days', [EnergyController::class, 'days']);

        Route::get('/analytics/dashboard', [AnalyticsController::class, 'dashboard']);
        Route::get('/analytics/reporting', [AnalyticsController::class, 'reporting']);
        Route::get('/analytics/website-visits', WebsiteVisitsController::class);
        Route::get('/analytics/visits-per-hour', VisitsPerHourController::class);
        Route::get('/day-totals', [DayTotalsController::class, 'index']);
        Route::get('/day-totals/export', [DayTotalsController::class, 'export']);

        // Dagtotalen naar de boekhouding
        Route::get('/accounting', [AccountingExportController::class, 'show']);
        Route::put('/accounting/settings', [AccountingExportController::class, 'updateSettings']);
        Route::post('/accounting/send', [AccountingExportController::class, 'send']);

        // Mailassistent
        Route::get('/mail-assistant', [MailAssistantController::class, 'index']);
        Route::post('/mail-assistant/check', [MailAssistantController::class, 'check']);
        Route::get('/mail-assistant/settings', [MailAssistantController::class, 'settings']);
        Route::put('/mail-assistant/settings', [MailAssistantController::class, 'updateSettings']);
        Route::post('/mail-assistant/settings/test', [MailAssistantController::class, 'testConnection']);
        Route::get('/mail-assistant/faqs', [MailAssistantController::class, 'faqs']);
        Route::post('/mail-assistant/faqs', [MailAssistantController::class, 'storeFaq']);
        Route::post('/mail-assistant/faqs/bulk', [MailAssistantController::class, 'storeFaqsBulk']);
        Route::post('/mail-assistant/faqs/website/pages', [MailAssistantController::class, 'websitePages']);
        Route::post('/mail-assistant/faqs/website/extract', [MailAssistantController::class, 'websiteExtract']);
        Route::put('/mail-assistant/faqs/{faq}', [MailAssistantController::class, 'updateFaq']);
        Route::delete('/mail-assistant/faqs/{faq}', [MailAssistantController::class, 'destroyFaq']);
        Route::get('/mail-assistant/messages/{message}', [MailAssistantController::class, 'show']);
        Route::put('/mail-assistant/messages/{message}/draft', [MailAssistantController::class, 'updateDraft']);
        Route::post('/mail-assistant/messages/{message}/send', [MailAssistantController::class, 'send']);
        Route::post('/mail-assistant/messages/{message}/regenerate', [MailAssistantController::class, 'regenerate']);
        Route::post('/mail-assistant/messages/{message}/status', [MailAssistantController::class, 'updateStatus']);

        Route::get('/badge-templates', [BadgeTemplateController::class, 'index']);
        Route::post('/badge-templates', [BadgeTemplateController::class, 'store']);
        Route::post('/badge-templates/media', [BadgeTemplateController::class, 'uploadMedia']);
        Route::put('/badge-templates/{badgeTemplate}', [BadgeTemplateController::class, 'update']);
        Route::delete('/badge-templates/{badgeTemplate}', [BadgeTemplateController::class, 'destroy']);

        // Speelplekken (arcadekasten, LAN-PC's, couch-setups) + QR
        Route::get('/setups', [SetupController::class, 'index']);
        Route::post('/setups', [SetupController::class, 'store']);
        Route::post('/setups/reorder', [SetupController::class, 'reorder']);
        Route::post('/setups/zones/rename', [SetupController::class, 'renameZone']);
        Route::put('/setups/{setup}', [SetupController::class, 'update']);
        Route::post('/setups/{setup}/regenerate-qr', [SetupController::class, 'regenerateQr']);
        Route::delete('/setups/{setup}', [SetupController::class, 'destroy']);

        // Onbemande toestellen (kiosk, Playscope)
        Route::get('/venue-devices', [VenueDeviceController::class, 'index']);
        Route::post('/venue-devices/claim', [VenueDeviceController::class, 'claim']);
        Route::put('/venue-devices/admin-pin', [VenueDeviceController::class, 'updateAdminPin']);   // vóór {venueDevice}
        Route::put('/venue-devices/{venueDevice}', [VenueDeviceController::class, 'update']);
        Route::put('/venue-devices/{venueDevice}/settings', [VenueDeviceController::class, 'updateSettings']);
        Route::delete('/venue-devices/{venueDevice}', [VenueDeviceController::class, 'destroy']);
        // Bediening op afstand (Playscope): game stoppen, herstarten, bericht, ...
        Route::get('/venue-devices/{venueDevice}/commands', [VenueDeviceCommandController::class, 'index']);
        Route::post('/venue-devices/{venueDevice}/commands', [VenueDeviceCommandController::class, 'store']);
        // Playscope-tablets: games (url-sjablonen) en alle tablets tegelijk op een game zetten
        Route::get('/tablet-games', [TabletGameController::class, 'index']);
        Route::post('/tablet-games', [TabletGameController::class, 'store']);
        Route::post('/tablet-games/launch', [TabletGameController::class, 'launch']);   // vóór {tabletGame}
        Route::put('/tablet-games/{tabletGame}', [TabletGameController::class, 'update']);
        Route::delete('/tablet-games/{tabletGame}', [TabletGameController::class, 'destroy']);
        Route::post('/tablet-games/{tabletGame}/artwork/{slot}', [TabletGameController::class, 'storeArtwork'])->whereIn('slot', ['logo', 'background']);
        Route::delete('/tablet-games/{tabletGame}/artwork/{slot}', [TabletGameController::class, 'destroyArtwork'])->whereIn('slot', ['logo', 'background']);
        // Groepen Playscope-toestellen met automatische rotatie (bv. racers met TeknoParrot)
        Route::get('/device-groups', [DeviceGroupController::class, 'index']);
        Route::post('/device-groups', [DeviceGroupController::class, 'store']);
        Route::put('/device-groups/{deviceGroup}', [DeviceGroupController::class, 'update']);
        Route::delete('/device-groups/{deviceGroup}', [DeviceGroupController::class, 'destroy']);
        Route::post('/device-groups/{deviceGroup}/next', [DeviceGroupController::class, 'next']);
        Route::post('/device-groups/{deviceGroup}/pause', [DeviceGroupController::class, 'pause']);

        // Eigen spellen (TubeGames, ORBLES, ...): welk spel op welk toestel, versies vrijgeven of terugdraaien
        Route::get('/own-games', [OwnGameController::class, 'index']);
        Route::put('/own-games/test-devices/{venueDevice}', [OwnGameController::class, 'setTestDevice']);
        Route::put('/own-games/{ownGame}/devices/{venueDevice}', [OwnGameController::class, 'setDevice']);
        Route::put('/own-games/{ownGame}/auto-update', [OwnGameController::class, 'setAutoUpdate']);
        Route::post('/own-games/{ownGame}/release', [OwnGameController::class, 'release']);
        Route::post('/own-games/{ownGame}/rollback', [OwnGameController::class, 'rollback']);
        Route::post('/own-games/{ownGame}/restore', [OwnGameController::class, 'restore']);

        // Stroom: DIRIGERA-hubs, opstartgolven, stekker ↔ speelplek (koppelen gebeurt aan de kassa)
        Route::get('/power', [PowerController::class, 'index']);
        Route::post('/power/hubs', [PowerController::class, 'storeHub']);
        Route::put('/power/hubs/{powerHub}', [PowerController::class, 'updateHub']);
        Route::post('/power/hubs/{powerHub}/unpair', [PowerController::class, 'unpairHub']);
        Route::delete('/power/hubs/{powerHub}', [PowerController::class, 'destroyHub']);
        Route::post('/power/plugs/create-setups', [PowerController::class, 'createSetupsForPlugs']);
        Route::post('/power/plugs/auto-waves', [PowerController::class, 'autoWaves']);
        Route::put('/power/plugs/{powerPlug}', [PowerController::class, 'updatePlug']);
        Route::delete('/power/plugs/{powerPlug}', [PowerController::class, 'destroyPlug']);
        Route::post('/power/waves/reorder', [PowerController::class, 'reorderWaves']);   // vóór {powerWave}
        Route::post('/power/waves', [PowerController::class, 'storeWave']);
        Route::put('/power/waves/{powerWave}', [PowerController::class, 'updateWave']);
        Route::delete('/power/waves/{powerWave}', [PowerController::class, 'destroyWave']);

        // Games (catalogus gevoed door Playscope) + categorieën
        Route::get('/games', [GameController::class, 'index']);
        Route::get('/games/summary', [GameController::class, 'summary']);
        Route::post('/games/mark-all-reviewed', [GameController::class, 'markAllReviewed']);
        Route::post('/games/fetch-metadata', [GameController::class, 'fetchMetadata']);
        Route::post('/games/fetch-banners', [BannerController::class, 'fetchGames']);
        Route::put('/games/{game}', [GameController::class, 'update']);
        // Banners voor Frontdesk → Zaal (Steam / SteamGridDB / Arcade Database / upload)
        Route::get('/games/{game}/banner/candidates', [BannerController::class, 'gameCandidates']);
        Route::post('/games/{game}/banner', [BannerController::class, 'storeGame']);
        Route::delete('/games/{game}/banner', [BannerController::class, 'destroyGame']);
        Route::post('/setups/auto-banners', [BannerController::class, 'autoSetups']);
        Route::get('/setups/{setup}/banner/candidates', [BannerController::class, 'setupCandidates']);
        Route::post('/setups/{setup}/banner', [BannerController::class, 'storeSetup']);
        Route::delete('/setups/{setup}/banner', [BannerController::class, 'destroySetup']);
        Route::delete('/games/{game}', [GameController::class, 'destroy']);
        Route::post('/game-categories', [GameController::class, 'storeCategory']);
        Route::post('/game-categories/reorder', [GameController::class, 'reorderCategories']);
        Route::put('/game-categories/{gameCategory}', [GameController::class, 'updateCategory']);
        Route::delete('/game-categories/{gameCategory}', [GameController::class, 'destroyCategory']);

        Route::get('/staff', [StaffController::class, 'index']);
        Route::post('/staff', [StaffController::class, 'store']);
        Route::post('/staff/reorder', [StaffController::class, 'reorder']);
        Route::put('/staff/{staff}', [StaffController::class, 'update']);
        Route::delete('/staff/{staff}', [StaffController::class, 'destroy']);

        Route::get('/staff-attendance', [StaffAttendanceManagementController::class, 'index']);
        Route::put('/staff-attendance/{staffAttendance}', [StaffAttendanceManagementController::class, 'update']);
        Route::delete('/staff-attendance/{staffAttendance}', [StaffAttendanceManagementController::class, 'destroy']);

        // Maandprestaties (overname naar sociaal secretariaat / Liantis)
        Route::get('/staff-payroll', [StaffPayrollController::class, 'index']);
        Route::put('/staff-payroll/absence', [StaffPayrollController::class, 'setAbsence']);
        Route::post('/staff-payroll/checkins', [StaffPayrollController::class, 'storeCheckin']);
        Route::post('/staff-payroll/submit', [StaffPayrollController::class, 'submit']);

        // Uurroosters (V017): rollen, algemeen slot-rooster, weekplanning
        Route::get('/roster-roles', [RosterRoleController::class, 'index']);
        Route::post('/roster-roles', [RosterRoleController::class, 'store']);
        Route::post('/roster-roles/reorder', [RosterRoleController::class, 'reorder']);
        Route::put('/roster-roles/{role}', [RosterRoleController::class, 'update']);
        Route::delete('/roster-roles/{role}', [RosterRoleController::class, 'destroy']);

        Route::get('/rosters', [RosterController::class, 'index']);
        Route::get('/rosters/slots', [RosterController::class, 'slots']);
        Route::post('/rosters/slots', [RosterController::class, 'storeSlot']);
        Route::put('/rosters/slots/{slot}', [RosterController::class, 'updateSlot']);
        Route::delete('/rosters/slots/{slot}', [RosterController::class, 'destroySlot']);

        Route::get('/rosters/week', [RosterController::class, 'week']);
        Route::post('/rosters/week/generate', [RosterController::class, 'generateWeek']);
        Route::post('/rosters/week/reset', [RosterController::class, 'resetWeek']);

        Route::post('/rosters/shifts', [RosterController::class, 'storeShift']);
        Route::put('/rosters/shifts/{shift}', [RosterController::class, 'updateShift']);
        Route::delete('/rosters/shifts/{shift}', [RosterController::class, 'destroyShift']);
        Route::post('/rosters/shifts/{shift}/assignments', [RosterController::class, 'addAssignment']);
        Route::delete('/rosters/assignments/{assignment}', [RosterController::class, 'removeAssignment']);
        Route::post('/rosters/shifts/{shift}/move', [RosterController::class, 'moveShift']);
        Route::post('/rosters/assignments/{assignment}/move', [RosterController::class, 'moveAssignment']);
        Route::put('/rosters/assignments/{assignment}', [RosterController::class, 'reassign']);

        Route::get('/roster-leave', [RosterLeaveController::class, 'index']);
        Route::post('/roster-leave', [RosterLeaveController::class, 'store']);
        Route::put('/roster-leave/{leave}', [RosterLeaveController::class, 'update']);
        Route::delete('/roster-leave/{leave}', [RosterLeaveController::class, 'destroy']);
        Route::post('/roster-leave/{leave}/approve', [RosterLeaveController::class, 'approve']);
        Route::post('/roster-leave/{leave}/reject', [RosterLeaveController::class, 'reject']);

        Route::get('/catering-options', [CateringOptionController::class, 'index']);
        Route::post('/catering-options', [CateringOptionController::class, 'store']);
        Route::put('/catering-options/{cateringOption}', [CateringOptionController::class, 'update']);
        Route::delete('/catering-options/{cateringOption}', [CateringOptionController::class, 'destroy']);
        Route::post('/catering-options/reorder', [CateringOptionController::class, 'reorder']);

        Route::get('/catering-options/{cateringOption}/products', [CateringOptionProductController::class, 'index']);
        Route::post('/catering-options/{cateringOption}/products', [CateringOptionProductController::class, 'store']);
        Route::post('/catering-options/{cateringOption}/products/reorder', [CateringOptionProductController::class, 'reorder']);

        Route::put('/catering-option-products/{cateringOptionProduct}', [CateringOptionProductController::class, 'update']);
        Route::delete('/catering-option-products/{cateringOptionProduct}', [CateringOptionProductController::class, 'destroy']);

        Route::get('/voucher-templates', [VoucherTemplateController::class, 'index']);
        Route::post('/voucher-templates', [VoucherTemplateController::class, 'store']);
        Route::put('/voucher-templates/{voucherTemplate}', [VoucherTemplateController::class, 'update']);
        Route::delete('/voucher-templates/{voucherTemplate}', [VoucherTemplateController::class, 'destroy']);

        Route::get('/cards', [PhysicalCardController::class, 'index']);
        Route::post('/cards', [PhysicalCardController::class, 'store']);
        Route::post('/cards/bulk-member-cards', [PhysicalCardController::class, 'bulkCreateMemberCards']);
        Route::put('/cards/{card}', [PhysicalCardController::class, 'update']);
        Route::delete('/cards/{card}', [PhysicalCardController::class, 'destroy']);
        Route::post('/cards/{card}/render-image', [PhysicalCardController::class, 'uploadRenderImage']);
        Route::post('/cards/{card}/mark-printed', [PhysicalCardController::class, 'markPrinted']);
        Route::get('/cards/{card}/pdf', [PhysicalCardController::class, 'pdf']);

        Route::get('/mail-logs', [MailLogController::class, 'index']);
        Route::get('/mail-logs/{mailLog}', [MailLogController::class, 'show']);

        // E-mailtemplates
        Route::get('/email-templates', [BackofficeEmailTemplateController::class, 'index']);
        Route::put('/email-templates/{key}', [BackofficeEmailTemplateController::class, 'update']);
        Route::post('/email-templates/{key}/reset', [BackofficeEmailTemplateController::class, 'reset']);
        Route::post('/email-templates/{key}/preview', [BackofficeEmailTemplateController::class, 'preview']);

        // Openingsuren
        Route::get('/opening-hours', [OpeningHoursController::class, 'index']);
        Route::post('/opening-hours', [OpeningHoursController::class, 'saveHours']);
        Route::get('/booking-form-config', [BookingFormConfigController::class, 'index']);
        Route::post('/booking-form-config', [BookingFormConfigController::class, 'save']);
        Route::post('/opening-hours/exceptions', [OpeningHoursController::class, 'storeException']);
        Route::delete('/opening-hours/exceptions/{exception}', [OpeningHoursController::class, 'destroyException']);

        // Aankopen van particulieren (aankoopborderel met digitale handtekening)
        Route::get('/purchases', [PrivatePurchaseController::class, 'index']);
        Route::get('/purchases/defaults', [PrivatePurchaseController::class, 'defaults']);
        Route::post('/purchases', [PrivatePurchaseController::class, 'store']);
        Route::get('/purchases/{purchase}', [PrivatePurchaseController::class, 'show'])->whereNumber('purchase');
        Route::put('/purchases/{purchase}', [PrivatePurchaseController::class, 'update'])->whereNumber('purchase');
        Route::delete('/purchases/{purchase}', [PrivatePurchaseController::class, 'destroy'])->whereNumber('purchase');
        Route::post('/purchases/{purchase}/share', [PrivatePurchaseController::class, 'share'])->whereNumber('purchase');
        Route::post('/purchases/{purchase}/paid', [PrivatePurchaseController::class, 'markPaid'])->whereNumber('purchase');
        Route::post('/purchases/{purchase}/unpaid', [PrivatePurchaseController::class, 'markUnpaid'])->whereNumber('purchase');
        Route::post('/purchases/{purchase}/cancel', [PrivatePurchaseController::class, 'cancel'])->whereNumber('purchase');
        Route::post('/purchases/{purchase}/resend-pdf', [PrivatePurchaseController::class, 'resendPdf'])->whereNumber('purchase');
        Route::get('/purchases/{purchase}/pdf', [PrivatePurchaseController::class, 'pdf'])->whereNumber('purchase');
        Route::post('/purchases/{purchase}/photos', [PrivatePurchaseController::class, 'uploadPhoto'])->whereNumber('purchase');
        Route::get('/purchases/{purchase}/photos/{index}', [PrivatePurchaseController::class, 'photo'])->whereNumber(['purchase', 'index']);
        Route::delete('/purchases/{purchase}/photos/{index}', [PrivatePurchaseController::class, 'deletePhoto'])->whereNumber(['purchase', 'index']);

        // Klantenscherm (skin + filmpjes)
        // Zaakgegevens: adres, logo, bon footer, gezinsabonnement, nieuwsbrief, WeFact
        Route::get('/tenant-settings', [TenantSettingsController::class, 'show']);
        Route::post('/tenant-settings', [TenantSettingsController::class, 'update']);

        Route::get('/display-skin', [DisplaySkinController::class, 'show']);
        Route::put('/display-skin', [DisplaySkinController::class, 'update']);
        Route::post('/display-skin/videos', [DisplaySkinController::class, 'storeVideo']);
        Route::post('/display-skin/videos/reorder', [DisplaySkinController::class, 'reorder']);
        Route::post('/display-skin/videos/{video}/chunk', [DisplaySkinController::class, 'chunk'])->whereNumber('video');
        Route::post('/display-skin/videos/{video}/complete', [DisplaySkinController::class, 'complete'])->whereNumber('video');
        Route::post('/display-skin/videos/{video}/retry', [DisplaySkinController::class, 'retry'])->whereNumber('video');
        Route::get('/display-skin/videos/{video}/file', [DisplaySkinController::class, 'file'])->whereNumber('video');
        Route::put('/display-skin/videos/{video}', [DisplaySkinController::class, 'updateVideo'])->whereNumber('video');
        Route::delete('/display-skin/videos/{video}', [DisplaySkinController::class, 'destroyVideo'])->whereNumber('video');
    });
});
