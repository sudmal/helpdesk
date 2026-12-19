<?php

use App\Http\Controllers\Api\ActController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConnectionRequestController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SpeedtestController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\ScheduleController;
use App\Models\Material;
use App\Models\Promotion;
use App\Models\ServiceType;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\PbxController;
use App\Http\Controllers\Api\AddressSyncController;

Route::post('/pbx/incoming', [PbxController::class, 'webhook']);
Route::post('/pbx/recording', [PbxController::class, 'recording']);

// Приём справочника адресов от ЛанБиллинга/Felix КТВ -- вызывается скриптом
// на стороне биллинга (пуш, не пулл), см. AddressSyncController и память
// project-billing-address-sync-plan-20261204.
Route::post('/billing/addresses/sync', [AddressSyncController::class, 'sync'])
    // 30/min мало для полного бэкфилла (ЛанБиллинг ~103 батча на 15k записей),
    // эндпоинт уже закрыт IP-whitelist'ом + токеном, абузы извне не боимся.
    ->middleware('throttle:300,1');

// Приём заявок с общего сайта фирмы -- вызывается СЕРВЕРОМ сайта (не браузером
// посетителя), токен + опциональный IP-allowlist, тот же паттерн, что и
// SyncController::storeLegacy(). См. память project-website-connection-intake.
Route::post('/public/connection-requests', [ConnectionRequestController::class, 'storeFromWebsite'])
    ->middleware('throttle:30,1');

// Результаты внутреннего speedtest (speed.vega8.ru) -- вызывается nginx самого
// speedtest-сервера (токен + опциональный IP-allowlist), см. SpeedtestController.
Route::post('/public/speedtest-results', [SpeedtestController::class, 'store'])
    ->middleware('throttle:120,1');

Route::get('/attachments/{attachment}/content', [App\Http\Controllers\AttachmentController::class, 'mobileContent'])
    ->middleware('signed')->name('attachments.mobile-content');

Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/auth/logout',                    [AuthController::class,  'logout']);
    Route::get('/profile',                         [ProfileController::class, 'show']);
    Route::put('/profile',                         [ProfileController::class, 'update']);
    Route::get('/tickets',                         [TicketController::class, 'index']);
    Route::get('/tickets/{ticket}',                [TicketController::class, 'show']);
    Route::post('/tickets/{ticket}/comments',      [TicketController::class, 'addComment']);
    Route::post('/tickets/{ticket}/transfer-to-pon', [TicketController::class, 'transferToPon'])->withTrashed();
    Route::post('/tickets/{ticket}/close',         [TicketController::class, 'close']);
    Route::post('/tickets/{ticket}/attachments',   [TicketController::class, 'addAttachment']);
    Route::post('/tickets/{ticket}/reopen',        [TicketController::class, 'reopen']);
    Route::post('/tickets/{ticket}/reschedule',    [TicketController::class, 'reschedule']);
    Route::post('/tickets/{ticket}/cancel',        [TicketController::class, 'cancel']);

    Route::get('/connection-requests',                                        [ConnectionRequestController::class, 'index']);
    Route::post('/connection-requests',                                       [ConnectionRequestController::class, 'store']);
    Route::post('/connection-requests/{connectionRequest}/comments', [ConnectionRequestController::class, 'addComment']);
    Route::get('/connection-requests/{connectionRequest}',                    [ConnectionRequestController::class, 'show']);
    Route::put('/connection-requests/{connectionRequest}',                    [ConnectionRequestController::class, 'update']);
    Route::post('/connection-requests/{connectionRequest}/close',             [ConnectionRequestController::class, 'close']);
    Route::post('/connection-requests/{connectionRequest}/mark-called',       [ConnectionRequestController::class, 'markCalled']);
    Route::post('/connection-requests/{connectionRequest}/feasibility',       [ConnectionRequestController::class, 'feasibility']);
    Route::post('/connection-requests/{connectionRequest}/cancel',           [ConnectionRequestController::class, 'cancel']);
    Route::delete('/connection-requests/{connectionRequest}',                 [ConnectionRequestController::class, 'destroy']);

    // Полевая часть workflow "Акты" — утверждение бригадиром, правка состава
    // материалов, подтверждение монтажником. Звенья ПЭО/Логистика/Абонотдел
    // намеренно не выведены в API — это офисные роли, работают только через веб.
    Route::get('/acts',                                 [ActController::class, 'index']);
    Route::get('/acts/{act}',                          [ActController::class, 'show']);
    Route::post('/acts/{act}/approve',                  [ActController::class, 'approve']);
    Route::post('/acts/{act}/materials',                [ActController::class, 'addMaterial']);
    Route::put('/acts/{act}/materials/{material}',      [ActController::class, 'updateMaterial']);
    Route::delete('/acts/{act}/materials/{material}',   [ActController::class, 'removeMaterial']);
    Route::post('/acts/{act}/acknowledge',              [ActController::class, 'acknowledge']);
    Route::put('/acts/{act}/promotion',                   [ActController::class, 'updatePromotion']);

    Route::get('/service_types', function () {
        return response()->json(
            ServiceType::active()->get(['id', 'name', 'color'])
        );
    });

    Route::get('/schedule', [ScheduleController::class, 'index']);

    Route::get('/materials', function () {
        return response()->json(
            Material::active()->orderBy('sort_order')->get(['id', 'code', 'name', 'unit', 'price'])
        );
    });

    // Акции — для передачи promotion_id в /connection-requests/{id}/close
    // (всегда) и в /tickets/{id}/close (только когда ticket.type_allows_promotion,
    // см. фичу "Акции на обычных заявках", 2026-08-11) — справочником в
    // приложении не управляют, только выбор при закрытии.
    Route::get('/promotions', function () {
        return response()->json(
            Promotion::active()->get(['id', 'name', 'price'])
        );
    });
});
