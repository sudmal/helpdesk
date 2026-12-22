<?php

use App\Http\Controllers\{
    DashboardController,
    SyncController,
    ServiceTypeController,
    TicketController,
    CalendarController,
    TerritoryController,
    BrigadeController,
    AddressController,
    SettingsController,
    AttachmentController,
    LanBillingController,
    ConnectionRequestController,
    ServiceRequestController,
    PromotionController,
    ProfileController,
    DocsController,
    DepartmentController,
};
use Illuminate\Support\Facades\Route;

require __DIR__ . '/auth.php';

Route::middleware(['auth', 'active'])->group(function () {
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/pbx/lookup', [\App\Http\Controllers\PbxController::class, 'lookup'])->name('pbx.lookup');
    Route::get('/calls', [\App\Http\Controllers\CallLogController::class, 'index'])->name('calls.index');
    Route::put('/calls/telephony-groups', [\App\Http\Controllers\CallLogController::class, 'updateTelephonyGroups'])->name('calls.telephony-groups.update');
    Route::get('/calls/{call}/recording', [\App\Http\Controllers\CallLogController::class, 'recording'])->name('calls.recording');
    Route::get('/calls/{call}/recording/download', [\App\Http\Controllers\CallLogController::class, 'downloadRecording'])->name('calls.recording.download');

    // Р—Р°СЏРІРєРё РЅР° РїРѕРґРєР»СЋС‡РµРЅРёРµ
    Route::prefix('connection-requests')->name('connection-requests.')->group(function () {
        Route::get('/',                                   [ConnectionRequestController::class, 'index'])->name('index');
        Route::post('/',                                  [ConnectionRequestController::class, 'store'])->name('store');
        Route::put('/{connectionRequest}',                [ConnectionRequestController::class, 'update'])->name('update');
        Route::post('/{connectionRequest}/comments', [ConnectionRequestController::class, 'addComment'])->name('comment');
        Route::post('/{connectionRequest}/close',         [ConnectionRequestController::class, 'close'])->name('close');
        Route::post('/{connectionRequest}/add-act',       [ConnectionRequestController::class, 'addAct'])->name('add-act');
        Route::post('/{connectionRequest}/mark-called',   [ConnectionRequestController::class, 'markCalled'])->name('mark-called');
        Route::post('/{connectionRequest}/feasibility',   [ConnectionRequestController::class, 'feasibility'])->name('feasibility');
        Route::post('/{connectionRequest}/cancel',        [ConnectionRequestController::class, 'cancel'])->name('cancel');
        Route::get('/{connectionRequest}/detail',          [ConnectionRequestController::class, 'detail'])->name('detail');
        Route::delete('/{connectionRequest}',             [ConnectionRequestController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('referral-sources')->name('referral-sources.')->group(function () {
        Route::post('/',                 [App\Http\Controllers\ReferralSourceController::class, 'store'])->name('store');
        Route::put('/{referralSource}',  [App\Http\Controllers\ReferralSourceController::class, 'update'])->name('update');
        Route::delete('/{referralSource}', [App\Http\Controllers\ReferralSourceController::class, 'destroy'])->name('destroy');
    });

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/new-since', [DashboardController::class, 'newTicketsSince'])->name('dashboard.new-since');

    // Р—Р°СЏРІРєРё
    Route::prefix('tickets')->name('tickets.')->group(function () {
        Route::get('/',              [TicketController::class, 'index'])->name('index');
        Route::get('/create',        [TicketController::class, 'create'])->name('create');
        Route::get('/map',            [TicketController::class, 'map'])->name('map');
        Route::get('/map-data',        [TicketController::class, 'mapData'])->name('map-data');
        Route::get('/free-slot',      [TicketController::class, 'freeSlot'])->name('free-slot');
        Route::get('/occupied-slots', [TicketController::class, 'occupiedSlots'])->name('occupied-slots');
        Route::post('/',             [TicketController::class, 'store'])->name('store');
        Route::post('/bulk/close',      [TicketController::class, 'bulkClose'])->name('bulk.close');
        Route::post('/bulk/reschedule', [TicketController::class, 'bulkReschedule'])->name('bulk.reschedule');
        Route::get('/{ticket}',      [TicketController::class, 'show'])->name('show');
        Route::get('/{ticket}/edit', [TicketController::class, 'edit'])->name('edit');
        Route::put('/{ticket}',      [TicketController::class, 'update'])->name('update');
        Route::delete('/{ticket}',   [TicketController::class, 'destroy'])->name('destroy');
        Route::post('/{ticket}/start',   [TicketController::class, 'start'])->name('start');
        Route::post('/{ticket}/pause',   [TicketController::class, 'pause'])->name('pause');
        Route::post('/{ticket}/close',   [TicketController::class, 'close'])->name('close');
        Route::post('/{ticket}/cancel',  [TicketController::class, 'cancel'])->name('cancel');
        Route::post('/{ticket}/reopen',   [TicketController::class, 'reopen'])->name('reopen');
        Route::post('/{ticket}/postpone', [TicketController::class, 'postpone'])->name('postpone');
        Route::post('/{ticket}/assign',  [TicketController::class, 'assign'])->name('assign');
        Route::post('/{ticket}/transfer-to-pon', [TicketController::class, 'transferToPon'])->withTrashed()->name('transfer-to-pon');
        Route::post('/{ticket}/update-type', [TicketController::class, 'updateType'])->name('update-type');

        Route::post('/{ticket}/comments',[TicketController::class, 'addComment'])->name('comment');
    });

    // Р’Р»РѕР¶РµРЅРёСЏ
    Route::post('/attachments',              [AttachmentController::class, 'store'])->name('attachments.store');
    Route::delete('/attachments/{id}',       [AttachmentController::class, 'destroy'])->name('attachments.destroy');
    Route::get('/attachments/{attachment}/content', [AttachmentController::class, 'content'])->name('attachments.content');
    Route::get('/attachments/{id}/download', [AttachmentController::class, 'download'])->name('attachments.download');

    // РљР°Р»РµРЅРґР°СЂСЊ
    Route::prefix('calendar')->name('calendar.')->group(function () {
        Route::get('/',       [CalendarController::class, 'index'])->name('index');
        Route::get('/events', [CalendarController::class, 'events'])->name('events');
    });

    // РўРµСЂСЂРёС‚РѕСЂРёРё
    // Раздел /territories упразднён (2026-09-12) — управление территориями
    // объединено в Настройки → Территории. Store/update/destroy остались —
    // ими пользуется модалка на странице Настроек (те же роуты).
    Route::middleware('can:manage-settings')->prefix('territories')->name('territories.')->group(function () {
        Route::post('/',              [TerritoryController::class, 'store'])->name('store');
        Route::put('/{territory}',    [TerritoryController::class, 'update'])->name('update');
        Route::delete('/{territory}', [TerritoryController::class, 'destroy'])->name('destroy');
    });

    // РџСЂРѕСЃРјРѕС‚СЂ Р±СЂРёРіР°РґС‹ вЂ” РґРѕСЃС‚СѓРїРЅРѕ Р±СЂРёРіР°РґРёСЂСѓ СЃРІРѕРµР№ Р±СЂРёРіР°РґС‹
    Route::get('/brigades/{brigade}', [BrigadeController::class, 'show'])->name('brigades.show');

    // РЎРѕСЃС‚Р°РІ Р±СЂРёРіР°РґС‹ вЂ” РґРѕСЃС‚СѓРїРЅРѕ Р±СЂРёРіР°РґРёСЂСѓ СЃРІРѕРµР№ Р±СЂРёРіР°РґС‹
    Route::put('/brigades/{brigade}/members', [BrigadeController::class, 'updateMembers'])->name('brigades.members.update');

    // Р Р°СЃРїРёСЃР°РЅРёРµ Р±СЂРёРіР°Рґ вЂ” РґРѕСЃС‚СѓРїРЅРѕ Р±СЂРёРіР°РґРёСЂСѓ СЃРІРѕРµР№ Р±СЂРёРіР°РґС‹ (Р°РІС‚РѕСЂРёР·Р°С†РёСЏ РІ РєРѕРЅС‚СЂРѕР»Р»РµСЂРµ)
    Route::prefix('brigades/{brigade}/schedule')->name('brigades.schedule.')->group(function () {
        Route::get('/',          [App\Http\Controllers\BrigadeScheduleController::class, 'show'])->name('show');
        Route::get('/export',    [App\Http\Controllers\BrigadeScheduleController::class, 'export'])->name('export');
        Route::post('/save',     [App\Http\Controllers\BrigadeScheduleController::class, 'save'])->name('save');
        Route::post('/generate',       [App\Http\Controllers\BrigadeScheduleController::class, 'generate'])->name('generate');
        Route::post('/toggle-exclude', [App\Http\Controllers\BrigadeScheduleController::class, 'toggleExclude'])->name('toggle-exclude');
        Route::get('/logs',            [App\Http\Controllers\BrigadeScheduleController::class, 'logs'])->name('logs');
    });
    Route::patch('/brigades/{brigade}/min-workers', [BrigadeController::class, 'updateMinWorkers'])->name('brigades.min-workers');

    // Р‘СЂРёРіР°РґС‹ вЂ” С‚РѕР»СЊРєРѕ СѓРїСЂР°РІР»СЏСЋС‰РёРµ РЅР°СЃС‚СЂРѕР№РєР°РјРё
    Route::middleware('can:manage-settings')->prefix('brigades')->name('brigades.')->group(function () {
        Route::get('/',             [BrigadeController::class, 'index'])->name('index');
        Route::post('/',            [BrigadeController::class, 'store'])->name('store');
        Route::put('/{brigade}',    [BrigadeController::class, 'update'])->name('update');
        Route::delete('/{brigade}', [BrigadeController::class, 'destroy'])->name('destroy');
        Route::patch('/{brigade}/toggle-active', [BrigadeController::class, 'toggleActive'])->name('toggle-active');
    });

    // РђРґСЂРµСЃР°
    Route::prefix('addresses')->name('addresses.')->group(function () {
        Route::get('/',             [AddressController::class, 'index'])->name('index');
        Route::post('/',            [AddressController::class, 'store'])->name('store');
        Route::put('/{address}',    [AddressController::class, 'update'])->name('update');
        Route::delete('/city',      [AddressController::class, 'destroyCity'])->name('destroy-city');
        Route::delete('/street',    [AddressController::class, 'destroyStreet'])->name('destroy-street');
        Route::delete('/building',  [AddressController::class, 'destroyBuilding'])->name('destroy-building');
        Route::delete('/{address}', [AddressController::class, 'destroy'])->name('destroy');
        Route::patch('/{address}/geocode', [AddressController::class, 'storeGeocode'])->name('geocode');
        Route::post('/import',      [AddressController::class, 'import'])->name('import');
        Route::post('/bulk-set-type', [AddressController::class, 'bulkSetType'])->name('bulk-set-type');
        Route::post('/set-territory', [AddressController::class, 'setBuildingTerritory'])->name('set-territory');
        Route::patch('/rename-street', [AddressController::class, 'renameStreet'])->name('rename-street')->middleware('can:manage-settings');
        Route::patch('/rename-city',     [AddressController::class, 'renameCity'])->name('rename-city')->middleware('can:manage-settings');
        Route::patch('/rename-building', [AddressController::class, 'renameBuilding'])->name('rename-building')->middleware('can:manage-settings');
        Route::get('/search',       [AddressController::class, 'search'])->name('search');
        Route::get('/hierarchy',    [AddressController::class, 'hierarchy'])->name('hierarchy');
    });

    // LANBilling
    Route::get('/lanbilling/lookup', [LanBillingController::class, 'lookup'])->name('lanbilling.lookup');

    // РќР°СЃС‚СЂРѕР№РєРё
    Route::middleware('can:manage-settings')->prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');

        // РўРёРїС‹ Р·Р°СЏРІРѕРє
        Route::post('/ticket-types',          [SettingsController::class, 'storeType'])->name('ticket-types.store');
        Route::put('/ticket-types/{ticketType}',    [SettingsController::class, 'updateType'])->name('ticket-types.update');
        Route::delete('/ticket-types/{ticketType}', [SettingsController::class, 'destroyType'])->name('ticket-types.destroy');

        // РЎС‚Р°С‚СѓСЃС‹
        Route::post('/ticket-statuses',             [SettingsController::class, 'storeStatus'])->name('ticket-statuses.store');
        Route::put('/ticket-statuses/{ticketStatus}',    [SettingsController::class, 'updateStatus'])->name('ticket-statuses.update');
        Route::delete('/ticket-statuses/{ticketStatus}', [SettingsController::class, 'destroyStatus'])->name('ticket-statuses.destroy');

        // РџРѕР»СЊР·РѕРІР°С‚РµР»Рё
        Route::post('/users',        [SettingsController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}',  [SettingsController::class, 'updateUser'])->name('users.update');
        Route::delete('/users/{user}', [SettingsController::class, 'destroyUser'])->name('users.destroy');
        Route::post('/users/{user}/test-notify', [SettingsController::class, 'testNotify'])->name('users.test-notify');

        // РЈС‡Р°СЃС‚РєРё
        Route::post('/services',             [ServiceTypeController::class, 'store'])->name('services.store');
        Route::put('/services/{serviceType}',    [ServiceTypeController::class, 'update'])->name('services.update');
        Route::delete('/services/{serviceType}', [ServiceTypeController::class, 'destroy'])->name('services.destroy');

        // Акции по подключениям (справочник фиксированных цен)
        Route::post('/promotions',              [PromotionController::class, 'store'])->name('promotions.store');
        Route::put('/promotions/{promotion}',    [PromotionController::class, 'update'])->name('promotions.update');
        Route::delete('/promotions/{promotion}', [PromotionController::class, 'destroy'])->name('promotions.destroy');

        // Р РѕР»Рё
        Route::put('/roles/{role}',  [SettingsController::class, 'updateRole'])->name('roles.update');

        // Departments
        Route::post('/departments',               [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}',    [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        // РћР±С‰РёРµ РЅР°СЃС‚СЂРѕР№РєРё
        Route::put('/general', [SettingsController::class, 'updateGeneral'])->name('general.update');

        // РЎРѕСЂС‚РёСЂРѕРІРєР°
        Route::post('/sort/service-types', [SettingsController::class, 'sortServiceTypes'])->name('sort.service-types');
        Route::post('/sort/territories',   [SettingsController::class, 'sortTerritories'])->name('sort.territories');

        // РЈРІРµРґРѕРјР»РµРЅРёСЏ вЂ” СЂСѓС‡РЅРѕР№ Р·Р°РїСѓСЃРє
        Route::put('/notifications', [SettingsController::class, 'updateNotifications'])->name('notifications.update');
        Route::post('/notifications/daily-summary', [SettingsController::class, 'sendDailySummary'])->name('notifications.send-summary');
        Route::post('/notifications/evening-report',[SettingsController::class, 'sendEveningReport'])->name('notifications.send-report');

        // LANBilling
        Route::get('/lanbilling',    [SettingsController::class, 'lanbilling'])->name('lanbilling');
        Route::put('/lanbilling',    [SettingsController::class, 'updateLanbilling'])->name('lanbilling.update');

        // Р‘РµР·РѕРїР°СЃРЅРѕСЃС‚СЊ
        Route::get('/security/data',    [SettingsController::class, 'securityData'])->name('security.data');
        Route::put('/service-request-services', [SettingsController::class, 'updateServiceRequestServices'])->name('service-request-services.update');

        Route::post('/security/unblock', [SettingsController::class, 'unblockIp'])->name('security.unblock');
        Route::post('/security/whitelist', [SettingsController::class, 'updateSecurityWhitelist'])->name('security.whitelist.update');

        Route::get('/health/data', [SettingsController::class, 'healthData'])->name('health.data');
    });

    Route::get('/reports', [App\Http\Controllers\ReportsController::class, 'index'])->name('reports.index');
    Route::middleware('can:view-general-reports')->get('/reports/brigade-efficiency', [App\Http\Controllers\ReportsController::class, 'brigadeEfficiencyData'])->name('reports.brigade-efficiency');
    Route::middleware('can:view-general-reports')->get('/reports/territory-frequency', [App\Http\Controllers\ReportsController::class, 'territoryFrequencyData'])->name('reports.territory-frequency');
    Route::middleware('can:view-general-reports')->get('/reports/referral-source', [App\Http\Controllers\ReportsController::class, 'referralSourceData'])->name('reports.referral-source');
    Route::middleware('can:view-general-reports')->get('/reports/connections', [App\Http\Controllers\ReportsController::class, 'connectionRequestsData'])->name('reports.connections');
    // Доступ есть и у сотрудников с reports.view (ПЭО/Логистика/Абонотдел) тоже, см. ReportsController::materialDynamicsData
    Route::middleware(['auth', 'active'])->get('/reports/material-dynamics', [App\Http\Controllers\ReportsController::class, 'materialDynamicsData'])->name('reports.material-dynamics');
    // Доступ проверяется внутри метода: view-general-reports или reports.view (вкладка Работы/Материалы)
    Route::get('/reports/works-done', [App\Http\Controllers\ReportsController::class, 'worksDoneData'])->name('reports.works-done');
    Route::get('/reports/works-done/detail', [App\Http\Controllers\ReportsController::class, 'worksDoneDetailData'])->name('reports.works-done-detail');
    Route::middleware('can:view-general-reports')->get('/reports/survey', [App\Http\Controllers\SurveyController::class, 'report'])->name('reports.survey');
    Route::middleware('can:view-general-reports')->get('/reports/speedtest', [App\Http\Controllers\ReportsController::class, 'speedtestData'])->name('reports.speedtest');
    Route::middleware('can:view-general-reports')->get('/reports/distribution', [App\Http\Controllers\ReportsController::class, 'distributionData'])->name('reports.distribution');
    Route::middleware('can:view-general-reports')->get('/reports/call-stats', [App\Http\Controllers\ReportsController::class, 'callStatsData'])->name('reports.call-stats');
    Route::middleware('can:view-general-reports')->get('/reports/operator-load', [App\Http\Controllers\ReportsController::class, 'operatorLoadData'])->name('reports.operator-load');
    Route::middleware(['auth', 'active'])->prefix('acts')->name('acts.')->group(function () {
        Route::get('/', [App\Http\Controllers\ActController::class, 'index'])->name('index');

        // Массовая отправка в архив за период — только User::isSuperAdmin() (2026-10-16),
        // проверяется внутри самих методов ActController.
        Route::get('/bulk-archive/preview', [App\Http\Controllers\ActController::class, 'bulkArchivePreview'])->name('bulk-archive.preview');
        Route::post('/bulk-archive',        [App\Http\Controllers\ActController::class, 'bulkArchive'])->name('bulk-archive');

        // Опросные листы по актам (2026-09-24), права проверяются внутри SurveyController
        Route::get('/surveys/queue',                        [App\Http\Controllers\SurveyController::class, 'queue'])->name('surveys.queue');
        Route::get('/surveys/act/{act}',                    [App\Http\Controllers\SurveyController::class, 'showAct'])->name('surveys.act');
        Route::post('/surveys/act/{act}/complete',          [App\Http\Controllers\SurveyController::class, 'complete'])->name('surveys.complete');
        Route::post('/surveys/act/{act}/attempt',           [App\Http\Controllers\SurveyController::class, 'attempt'])->name('surveys.attempt');
        Route::post('/surveys/act/{act}/decline',           [App\Http\Controllers\SurveyController::class, 'decline'])->name('surveys.decline');
        Route::get('/surveys/settings',                     [App\Http\Controllers\SurveyController::class, 'settings'])->name('surveys.settings');
        Route::post('/surveys/settings/questions',          [App\Http\Controllers\SurveyController::class, 'storeQuestion'])->name('surveys.questions.store');
        Route::put('/surveys/settings/questions/{question}',  [App\Http\Controllers\SurveyController::class, 'updateQuestion'])->name('surveys.questions.update');
        Route::delete('/surveys/settings/questions/{question}', [App\Http\Controllers\SurveyController::class, 'destroyQuestion'])->name('surveys.questions.destroy');
        Route::post('/surveys/settings/reorder',            [App\Http\Controllers\SurveyController::class, 'reorderQuestions'])->name('surveys.questions.reorder');
        Route::put('/surveys/settings/targets',             [App\Http\Controllers\SurveyController::class, 'updateTargets'])->name('surveys.targets');
        Route::put('/surveys/settings/general',             [App\Http\Controllers\SurveyController::class, 'updateGeneral'])->name('surveys.general');

        Route::get('/{act}', [App\Http\Controllers\ActController::class, 'show'])->name('show');
        Route::get('/{act}/print', [App\Http\Controllers\ActController::class, 'print'])->name('print');
        Route::post('/{act}/approve', [App\Http\Controllers\ActController::class, 'approve'])->name('approve');
        Route::post('/{act}/cancel', [App\Http\Controllers\ActController::class, 'cancel'])->name('cancel');
        Route::post('/{act}/process-peo', [App\Http\Controllers\ActController::class, 'processPeo'])->name('process-peo');
        Route::post('/{act}/process-logistics', [App\Http\Controllers\ActController::class, 'processLogistics'])->name('process-logistics');
        Route::post('/{act}/process-subscriber-dept', [App\Http\Controllers\ActController::class, 'processSubscriberDept'])->name('process-subscriber-dept');
        Route::post('/{act}/complete', [App\Http\Controllers\ActController::class, 'complete'])->name('complete');
        Route::post('/{act}/materials', [App\Http\Controllers\ActController::class, 'addMaterial'])->name('materials.store');
        Route::put('/{act}/materials/{material}', [App\Http\Controllers\ActController::class, 'updateMaterial'])->name('materials.update');
        Route::delete('/{act}/materials/{material}', [App\Http\Controllers\ActController::class, 'removeMaterial'])->name('materials.destroy');
        Route::post('/{act}/acknowledge', [App\Http\Controllers\ActController::class, 'acknowledge'])->name('acknowledge');
        Route::put('/{act}/promotion', [App\Http\Controllers\ActController::class, 'updatePromotion'])->name('promotion.update');
        Route::put('/{act}/free', [App\Http\Controllers\ActController::class, 'updateFree'])->name('free.update');

        // Отчёты по расходу материалов/поступлениям от абонентов — переехали сюда из
        // раздела "Материалы" (см. память project-acts-feature). Доступ (reports.view)
        // проверяется внутри самих методов MaterialReportController, не middleware —
        // тот же паттерн, что уже был у reports.material-dynamics.
        Route::get('/report/consumption',    [App\Http\Controllers\MaterialReportController::class, 'consumption'])->name('report.consumption');
        Route::get('/report/monthly-matrix', [App\Http\Controllers\MaterialReportController::class, 'monthlyMatrix'])->name('report.monthly-matrix');
        Route::get('/report/forecast',       [App\Http\Controllers\MaterialReportController::class, 'forecast'])->name('report.forecast');
        Route::get('/report/export',         [App\Http\Controllers\MaterialReportController::class, 'exportCsv'])->name('report.export');
    });

    // Интерактивное обучение (onboarding-туры) — фронт отмечает тур пройденным
    // или скрытым через "больше не показывать", см. resources/js/Composables/useTour.js
    Route::post('/onboarding/{tour}/seen', [App\Http\Controllers\OnboardingController::class, 'markSeen'])->name('onboarding.seen');

    Route::get('/help', [App\Http\Controllers\HelpController::class, 'index'])->name('help');

    // Просмотрщик md-документации разработчика (docs/*.md) -- только admin,
    // ссылка на него -- в Справке, вкладка "Администраторы" (не в основном меню).
    Route::get('/docs', [DocsController::class, 'index'])->name('docs.index');

});

// РњР°С‚РµСЂРёР°Р»С‹ (СЃРїСЂР°РІРѕС‡РЅРёРє)
Route::resource('materials', App\Http\Controllers\MaterialController::class)
    ->except(['show', 'create', 'edit'])
    ->middleware(['auth', 'active']);

// Р Р°СЃС…РѕРґРЅРёРєРё РїРѕ Р·Р°СЏРІРєРµ
Route::post('tickets/{ticket}/materials', [App\Http\Controllers\MaterialController::class, 'storeForTicket'])
    ->name('tickets.materials.store')
    ->middleware(['auth', 'active']);

// Push СѓРІРµРґРѕРјР»РµРЅРёСЏ
Route::middleware(['auth', 'active'])->prefix('push')->group(function () {
    Route::get('/vapid-key',    [App\Http\Controllers\PushController::class, 'vapidKey'])->name('push.vapid-key');
    Route::post('/subscribe',   [App\Http\Controllers\PushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/unsubscribe', [App\Http\Controllers\PushController::class, 'unsubscribe'])->name('push.unsubscribe');
});


// Запросы на услуги
Route::middleware(['auth', 'active'])->prefix('service-requests')->name('service-requests.')->group(function () {
    Route::get('/',                         [ServiceRequestController::class, 'index'])->name('index');
    Route::post('/',                        [ServiceRequestController::class, 'store'])->name('store');
    Route::put('/{serviceRequest}',           [ServiceRequestController::class, 'update'])->name('update');
    Route::post('/{serviceRequest}/accept', [ServiceRequestController::class, 'accept'])->name('accept');
    Route::post('/{serviceRequest}/reject', [ServiceRequestController::class, 'reject'])->name('reject');
    Route::get('/{serviceRequest}/detail',  [ServiceRequestController::class, 'detail'])->name('detail');
    Route::delete('/{serviceRequest}',      [ServiceRequestController::class, 'destroy'])->name('destroy');
});
// Sync API (РґР»СЏ СЃРєСЂРёРїС‚Р° СЃРёРЅС…СЂРѕРЅРёР·Р°С†РёРё)
Route::post('/sync/ticket',        [SyncController::class, 'store'])->name('sync.ticket');
Route::post('/sync/legacy-ticket', [SyncController::class, 'storeLegacy'])->name('sync.legacy-ticket');

// АТС — состояние очереди (без CSRF, защищено токеном)
Route::post('/pbx/queue-status', [\App\Http\Controllers\PbxController::class, 'queueStatus'])->name('pbx.queue-status');
Route::middleware(['auth', 'active'])->get('/pbx/queue-history', [\App\Http\Controllers\PbxController::class, 'queueHistory'])->name('pbx.queue-history');
Route::middleware(['auth', 'active'])->get('/pbx/trunk-history', [\App\Http\Controllers\PbxController::class, 'trunkHistory'])->name('pbx.trunk-history');
Route::middleware(['auth', 'active'])->get('/pbx/queue-latest', [\App\Http\Controllers\PbxController::class, 'queueLatest'])->name('pbx.queue-latest');
Route::middleware(['auth', 'active'])->post('/pbx/trigger-cmd', [\App\Http\Controllers\PbxController::class, 'triggerCmd'])->name('pbx.trigger-cmd');
Route::post('/pbx/ivr-log', [\App\Http\Controllers\PbxController::class, 'ivrLog'])->name('pbx.ivr-log');
Route::post('/pbx/alert', [\App\Http\Controllers\PbxController::class, 'alert'])->name('pbx.alert');
Route::get('/pbx/dnd-status', [\App\Http\Controllers\PbxController::class, 'dndStatus'])->name('pbx.dnd-status');
Route::middleware(['auth', 'active'])->get('/ivr-log', [\App\Http\Controllers\IvrLogController::class, 'index'])->name('ivr-log.index');
Route::middleware(['auth', 'active'])->get('/pbx/ivr-log-data', [\App\Http\Controllers\IvrLogController::class, 'data'])->name('ivr-log.data');
Route::post('/pbx/dnd-log', [\App\Http\Controllers\PbxController::class, 'dndLog'])->name('pbx.dnd-log');

// Отчёты по сменам
Route::middleware(['auth', 'active'])->prefix('pbx/shift-reports')->name('pbx.shift-reports.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ShiftReportController::class, 'index'])->name('index');
    // ВАЖНО: до {shiftReport} -- иначе "current" пытается забиндиться как ID
    Route::get('/current', [\App\Http\Controllers\ShiftReportController::class, 'current'])->name('current');
    Route::get('/audit', [\App\Http\Controllers\ShiftReportController::class, 'audit'])->name('audit');
    Route::get('/{shiftReport}', [\App\Http\Controllers\ShiftReportController::class, 'show'])->name('show');
    Route::middleware('can:manage-settings')->post('/regenerate', [\App\Http\Controllers\ShiftReportController::class, 'regenerate'])->name('regenerate');
});
Route::middleware(['auth', 'active'])->prefix('pbx/shift-definitions')->name('pbx.shift-definitions.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ShiftReportController::class, 'definitions'])->name('index');
    Route::middleware('can:manage-settings')->post('/', [\App\Http\Controllers\ShiftReportController::class, 'storeDefinition'])->name('store');
    Route::middleware('can:manage-settings')->put('/{definition}', [\App\Http\Controllers\ShiftReportController::class, 'updateDefinition'])->name('update');
    Route::middleware('can:manage-settings')->delete('/{definition}', [\App\Http\Controllers\ShiftReportController::class, 'destroyDefinition'])->name('destroy');
});

// Telegram Bot
Route::post('/telegram/webhook', [App\Http\Controllers\TelegramController::class, 'webhook'])
    ->name('telegram.webhook');
Route::post('/telegram/set-webhook', [App\Http\Controllers\TelegramController::class, 'setWebhook'])
    ->middleware(['auth', 'active', 'can:manage-settings'])
    ->name('telegram.set-webhook');

// Постоянная ссылка на актуальную версию APK -- не меняется между релизами
// (в отличие от apk_url внутри version.json, который меняется на каждый
// релиз). Публичный маршрут без авторизации -- та же логика доступа, что и
// у самих статических .apk-файлов в public/apk/. При выкладке новой версии
// обновляется только version.json, эта ссылка сама подхватит новый файл.
Route::get('/apk/get', function () {
    $path = public_path('apk/version.json');
    abort_unless(is_file($path), 404);

    $data = json_decode(file_get_contents($path), true);
    $url  = $data['apk_url'] ?? null;
    abort_unless($url, 404);

    return redirect($url);
})->name('apk.get');



