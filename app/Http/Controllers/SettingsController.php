<?php

namespace App\Http\Controllers;

use App\Models\{TicketType, TicketStatus, User, Role, Department, Territory, ServiceType, SystemSetting, Brigade, Promotion};
use App\Console\Commands\{SendDailySummary, SendEveningReport};
use App\Services\HealthReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Hash, Artisan, DB};
use Inertia\Inertia;

class SettingsController extends Controller
{
    /**
     * Пользователи + активность по трём каналам: веб (сессия, троттлится в
     * EnsureUserIsActive), веб-приложение (PWA app.vega8.ru, токен Sanctum
     * с именем "pwa") и API (Android-приложение и всё остальное, токен
     * с любым другим именем -- сейчас "mobile"). "Онлайн" -- активность
     * в последние 5 минут; если канал вообще не использовался, просто
     * последняя активность = null, фронт покажет "не использовалось".
     */
    private function usersWithActivity()
    {
        $threshold = now()->subMinutes(5);

        return User::with(['role', 'department', 'territories', 'brigades', 'tokens'])
            ->orderBy('name')->get()
            ->each(function (User $u) use ($threshold) {
                $pwaToken = $u->tokens->where('name', 'pwa')->sortByDesc('last_used_at')->first();
                $apiToken = $u->tokens->where('name', '!=', 'pwa')->sortByDesc('last_used_at')->first();

                $u->setAttribute('activity', [
                    'web'    => [
                        'last'   => $u->last_web_seen_at,
                        'online' => $u->last_web_seen_at?->gt($threshold) ?? false,
                    ],
                    'webapp' => [
                        'last'   => $pwaToken?->last_used_at,
                        'online' => $pwaToken?->last_used_at?->gt($threshold) ?? false,
                    ],
                    'api'    => [
                        'last'   => $apiToken?->last_used_at,
                        'online' => $apiToken?->last_used_at?->gt($threshold) ?? false,
                    ],
                ]);
                $u->makeHidden('tokens')->makeVisible('description');
            });
    }

    /**
     * Матрица доступа к территориям (2026-09-12, Настройки → Территории) —
     * по каждому активному пользователю показывает, ОТКУДА у него доступ к
     * каждой территории: через бригаду, личное назначение (user_territory)
     * или администратор (хардкод-байпас в коде, без опоры на данные — см.
     * User::isAdmin() и память project-territory-visibility-system).
     *
     * Намеренно НЕ считает "Оператор/Начальник ТП/ПЭО/Логистика видят всё"
     * готовым фактом по роли — у этих ролей это обычное личное назначение
     * (им просто проставлены ВСЕ территории через бэкфилл/автосинк). Если
     * где-то реально не досинкали территорию — здесь будет видна пустая
     * ячейка вместо того, чтобы предположение по роли замаскировало дыру.
     */
    private function territoryAccessMatrixUsers()
    {
        // brigades.territories загружены явно (не через territoryBrigadeIds(),
        // который бы дал только id без привязки к конкретной бригаде) — нужно
        // знать ИМЕННО какая бригада даёт доступ к территории, для подсказки
        // на значке "Б" в UI (пользователь может состоять в нескольких бригадах).
        return User::with(['role', 'territories:id', 'brigades.territories:id,name'])
            ->where('is_active', true)
            ->get()
            ->map(function (User $u) {
                $isAdmin = $u->isAdmin();

                // territory_id => "Бригада А, Бригада Б" (на случай, если сразу
                // несколько бригад пользователя покрывают одну и ту же территорию)
                $brigadeTerritoryNames = collect();
                if (!$isAdmin) {
                    foreach ($u->brigades as $brigade) {
                        foreach ($brigade->territories as $territory) {
                            $brigadeTerritoryNames->push(['id' => $territory->id, 'brigade' => $brigade->name]);
                        }
                    }
                }
                $brigadeMap = $brigadeTerritoryNames
                    ->groupBy('id')
                    ->map(fn($rows) => $rows->pluck('brigade')->unique()->implode(', '));

                return [
                    'id'                     => $u->id,
                    'name'                   => $u->name,
                    'role'                   => $u->role?->name,
                    'role_slug'              => $u->role?->slug,
                    'is_admin'               => $isAdmin,
                    'brigades'               => $u->brigades->pluck('name')->implode(', ') ?: null,
                    'brigade_territory_names' => $brigadeMap,
                    'personal_territory_ids' => $isAdmin ? collect() : $u->territories->pluck('id')->values(),
                ];
            })
            ->sortBy([['role', 'asc'], ['name', 'asc']])
            ->values();
    }

    public function index()
    {
        $this->authorize('manage-settings');

        return Inertia::render('Settings/Index', [
            'ticketTypes'      => TicketType::orderBy('sort_order')->get(),
            'ticketStatuses'   => TicketStatus::orderBy('sort_order')->get(),
            'serviceTypes'     => ServiceType::orderBy('sort_order')->get(),
            'promotions'       => Promotion::orderBy('sort_order')->orderBy('name')->get(),
            'users'            => $this->usersWithActivity(),
            'roles'            => Role::orderBy('name')->get(),
            'departments'      => Department::withCount('users')->orderBy('sort_order')->get(),
            // Перенесено со страницы /territories (2026-09-12, раздел
            // упразднён, весь функционал объединён здесь) — всегда все
            // территории независимо от роли смотрящего, с описанием и
            // списком привязанных бригад, как было на прежней странице.
            'territories'      => Territory::withCount('brigades')
                ->with('brigades:id,name')
                ->orderBy('sort_order')->orderBy('name')
                ->get(),
            'territoryAccessMatrix' => $this->territoryAccessMatrixUsers(),
            // territories:id,name — нужны в форме пользователя, чтобы при
            // выборе бригады показать/заблокировать её территории в списке
            // личных (2026-09-29, см. ActPolicy::scopeMatch).
            'brigades'         => Brigade::with('territories:id,name')->orderBy('name')->get(['id', 'name']),
            'serviceRequestServices' => $this->getServiceRequestServices(),
            'lanbillingEnabled' => (bool) SystemSetting::get('lanbilling_enabled', true),
            'lanbillingConfig' => [
                'url'   => config('lanbilling.url'),
                'login' => config('lanbilling.login'),
            ],
            'generalSettings'  => [
                'whitelist' => app(\App\Services\LoginThrottleService::class)->getWhitelistRaw(),
                'work_hours_start'      => SystemSetting::get('work_hours_start', '09:00'),
                'work_hours_end'        => SystemSetting::get('work_hours_end', '17:00'),
                'schedule_step_minutes' => SystemSetting::get('schedule_step_minutes', 30),
                'attachment_ttl_days'   => SystemSetting::get('attachment_ttl_days', 365),
                'work_days'             => SystemSetting::get('work_days', '1,2,3,4,5'),
                'login_captcha_attempts' => SystemSetting::get('login_captcha_attempts', 3),
                'login_block_attempts'   => SystemSetting::get('login_block_attempts', 6),
                'login_block_minutes'    => SystemSetting::get('login_block_minutes', 60),
                'user_inactivity_days'   => (int) SystemSetting::get('user_inactivity_days', User::DEFAULT_INACTIVITY_DAYS),
                'calls_show_session_icon' => (bool) SystemSetting::get('calls_show_session_icon', true),
            ],
            'notificationSettings' => [
                'daily_summary_enabled'  => (bool) SystemSetting::get('daily_summary_enabled', '1'),
                'daily_summary_time'     => SystemSetting::get('daily_summary_time', '08:00'),
                'evening_report_enabled' => (bool) SystemSetting::get('evening_report_enabled', '1'),
                'evening_report_time'    => SystemSetting::get('evening_report_time', '20:00'),
            ],
        ]);
    }

    // ── Типы заявок ──────────────────────────────────────────────────

    public function storeType(Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'             => 'required|string|max:100|unique:ticket_types,name',
            'color'            => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
            'sort_order'       => 'nullable|integer',
            'allows_promotion' => 'boolean',
        ]);
        TicketType::create($data);
        return back()->with('success', 'Тип добавлен');
    }

    public function updateType(Request $request, TicketType $ticketType)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'             => 'required|string|max:100|unique:ticket_types,name,' . $ticketType->id,
            'color'            => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
            'is_active'        => 'boolean',
            'sort_order'       => 'nullable|integer',
            'allows_promotion' => 'boolean',
        ]);
        $ticketType->update($data);
        return back()->with('success', 'Тип обновлён');
    }

    public function destroyType(TicketType $ticketType)
    {
        $this->authorize('manage-settings');
        if ($ticketType->tickets()->exists()) {
            return back()->withErrors(['type' => 'Нельзя удалить — есть связанные заявки']);
        }
        $ticketType->delete();
        return back()->with('success', 'Тип удалён');
    }

    // ── Статусы ──────────────────────────────────────────────────────

    public function storeStatus(Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'slug'             => 'required|string|max:50|unique:ticket_statuses,slug|alpha_dash',
            'color'            => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
            'is_final'         => 'boolean',
            'requires_comment' => 'boolean',
            'sort_order'       => 'nullable|integer',
        ]);
        TicketStatus::create($data);
        return back()->with('success', 'Статус добавлен');
    }

    public function updateStatus(Request $request, TicketStatus $ticketStatus)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'slug'             => 'required|string|max:50|alpha_dash|unique:ticket_statuses,slug,' . $ticketStatus->id,
            'color'            => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
            'is_final'         => 'boolean',
            'requires_comment' => 'boolean',
            'is_active'        => 'boolean',
            'sort_order'       => 'nullable|integer',
        ]);
        $ticketStatus->update($data);
        return back()->with('success', 'Статус обновлён');
    }

    public function destroyStatus(TicketStatus $ticketStatus)
    {
        $this->authorize('manage-settings');
        if ($ticketStatus->tickets()->exists()) {
            return back()->withErrors(['status' => 'Нельзя удалить — есть связанные заявки']);
        }
        $ticketStatus->delete();
        return back()->with('success', 'Статус удалён');
    }

    // ── Пользователи ─────────────────────────────────────────────────

    // Оператор ТП/Начальник ТП/ПЭО/Логистика по бизнес-правилам всегда
    // видят все сущности (заявки/акты/адреса/...) — реализовано через
    // данные (все территории проставлены в user_territory), а не через
    // хардкод в коде видимости, см. User::territoryScopeIds() и бэкфилл
    // 2026-08-04. Форма может присылать любой список чекбоксов (в т.ч.
    // неполный, если фронт вдруг не задизейблил их) — здесь принудительно
    // подменяем на ВСЕ территории, чтобы инвариант не мог случайно
    // разъехаться через эту форму. Admin не трогаем — у него отдельный
    // хардкод-байпас, который вообще не смотрит в user_territory.
    private function forceAllTerritoriesIfSeesEverything(int $roleId, array $territoryIds): array
    {
        $slug = Role::find($roleId)?->slug;
        if (in_array($slug, ['operator', 'head_support', 'peo', 'logistics'], true)) {
            return Territory::pluck('id')->all();
        }
        return $territoryIds;
    }

    public function storeUser(Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'             => 'required|string|max:200',
            'login'            => 'required|string|max:50|unique:users,login|alpha_dash',
            'email'            => 'nullable|email|unique:users,email|sometimes',
            'phone'            => 'nullable|string|max:20',
            'password'         => 'required|string|min:8|confirmed',
            'role_id'          => 'required|exists:roles,id',
            'department_id'    => 'nullable|exists:departments,id',
            'telegram_chat_id' => 'nullable|string|max:50',
            'max_chat_id'      => 'nullable|string|max:50',
            'notify_telegram'    => 'boolean',
            'notify_email'       => 'boolean',
            'notify_max'         => 'boolean',
            'notify_on_days_off' => 'boolean',
            'territory_ids'    => 'nullable|array',
            'territory_ids.*'  => 'exists:territories,id',
        ]);
        $data['password'] = Hash::make($data['password']);
        $territoryIds = $data['territory_ids'] ?? [];
        $brigadeId    = $request->input('brigade_id') ?: null;
        unset($data['territory_ids']);
        $territoryIds = $this->forceAllTerritoriesIfSeesEverything($data['role_id'], $territoryIds);

        $user = User::create($data);
        if ($territoryIds) {
            $user->territories()->sync($territoryIds);
        }
        if ($brigadeId) {
            $user->brigades()->sync([$brigadeId]);
        }
        return back()->with('success', 'Пользователь создан');
    }

    public function updateUser(Request $request, User $user)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'             => 'required|string|max:200',
            'login'            => 'required|string|max:50|alpha_dash|unique:users,login,' . $user->id,
            'email'            => 'nullable|email|unique:users,email,' . $user->id,
            'phone'            => 'nullable|string|max:20',
            'role_id'          => 'required|exists:roles,id',
            'department_id'    => 'nullable|exists:departments,id',
            'is_active'        => 'boolean',
            'telegram_chat_id' => 'nullable|string|max:50',
            'max_chat_id'      => 'nullable|string|max:50',
            'notify_telegram'    => 'boolean',
            'notify_email'       => 'boolean',
            'notify_max'         => 'boolean',
            'notify_on_days_off' => 'boolean',
            'territory_ids'    => 'nullable|array',
            'territory_ids.*'  => 'exists:territories,id',
        ]);

        if ($request->filled('password')) {
            $request->validate(['password' => 'min:8|confirmed']);
            $data['password'] = Hash::make($request->password);
        }

        $territoryIds = $data['territory_ids'] ?? [];
        $brigadeId    = $request->input('brigade_id') ?: null;
        unset($data['territory_ids']);
        $territoryIds = $this->forceAllTerritoriesIfSeesEverything($data['role_id'], $territoryIds);

        if (!$user->is_active && $request->boolean('is_active')) {
            $user->inactivity_started_at = now();
        }
        $user->update($data);
        $user->territories()->sync($territoryIds);
        if ($brigadeId) {
            $user->brigades()->sync([$brigadeId]);
        } else {
            $user->brigades()->detach();
        }

        return back()->with('success', 'Пользователь обновлён');
    }

    public function testNotify(Request $request, User $user)
    {
        $this->authorize('manage-settings');
        $request->validate(['channel' => 'required|in:email,telegram,max']);
        try {
            $user->notify(new \App\Notifications\TestNotification($user->name, $request->channel));
            return response()->json(['ok' => true, 'message' => 'Отправлено']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function destroyUser(User $user)
    {
        $this->authorize('manage-settings');
        if ($user->id === auth()->id()) {
            return back()->withErrors(['user' => 'Нельзя удалить себя']);
        }

        // tickets.created_by / ticket_comments.user_id / ticket_attachments.user_id
        // стоят на restrictOnDelete() сознательно (аудит заявок не должен указывать
        // в никуда) — у любого реально работавшего в системе пользователя такие
        // записи почти наверняка есть, значит DELETE предсказуемо упадёт в FK-
        // ошибку. Для таких пользователей единственный рабочий вариант —
        // деактивировать (галка "Активен" уже есть в редактировании), не удалять.
        if ($user->createdTickets()->exists() || $user->comments()->exists()) {
            return back()->withErrors(['user' =>
                'Нельзя удалить пользователя — с ним связаны заявки или комментарии в системе (нужны для истории). '
                . 'Деактивируйте его вместо удаления — снимите галку «Активен» в редактировании.']);
        }

        $user->territories()->detach();
        try {
            $user->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() === '23000') {
                return back()->withErrors(['user' =>
                    'Нельзя удалить пользователя — с ним связаны другие записи в системе. '
                    . 'Деактивируйте его вместо удаления — снимите галку «Активен» в редактировании.']);
            }
            throw $e;
        }
        return back()->with('success', 'Пользователь удалён');
    }

    // ── Роли ─────────────────────────────────────────────────────────

    public function updateRole(Request $request, Role $role)
    {
        $this->authorize('manage-settings');

        // Нельзя менять права роли admin через UI
        if ($role->slug === 'admin') {
            return back()->withErrors(['role' => 'Права роли Администратор нельзя изменить']);
        }

        $data = $request->validate([
            'name'          => 'required|string|max:100',
            'permissions'   => 'required|array',
            'permissions.*' => 'string',
        ]);

        $role->update($data);
        return back()->with('success', 'Роль обновлена');
    }

    // ── Уведомления (ручной запуск) ───────────────────────────────────

    public function sendDailySummary()
    {
        $this->authorize('manage-settings');
        Artisan::call('helpdesk:daily-summary');
        return response()->json(['ok' => true, 'message' => 'Утренняя сводка отправлена']);
    }

    public function sendEveningReport()
    {
        $this->authorize('manage-settings');
        Artisan::call('helpdesk:evening-report');
        return response()->json(['ok' => true, 'message' => 'Вечерний отчёт отправлен']);
    }

    public function updateNotifications(Request $request)
    {
        $this->authorize('manage-settings');
        $request->validate([
            'daily_summary_enabled'  => 'boolean',
            'daily_summary_time'     => 'required|date_format:H:i',
            'evening_report_enabled' => 'boolean',
            'evening_report_time'    => 'required|date_format:H:i',
        ]);
        SystemSetting::set('daily_summary_enabled',  $request->boolean('daily_summary_enabled') ? '1' : '0');
        SystemSetting::set('daily_summary_time',     $request->daily_summary_time);
        SystemSetting::set('evening_report_enabled', $request->boolean('evening_report_enabled') ? '1' : '0');
        SystemSetting::set('evening_report_time',    $request->evening_report_time);
        return back()->with('success', 'Настройки уведомлений сохранены');
    }

    // ── Общие настройки ─────────────────────────────────────────────────

    public function sortServiceTypes(\Illuminate\Http\Request $request)
    {
        $this->authorize('manage-settings');
        foreach ($request->order as $index => $id) {
            \App\Models\ServiceType::where('id', $id)->update(['sort_order' => $index]);
        }
        return response()->json(['ok' => true]);
    }

    public function sortTerritories(\Illuminate\Http\Request $request)
    {
        $this->authorize('manage-settings');
        foreach ($request->order as $index => $id) {
            \App\Models\Territory::where('id', $id)->update(['sort_order' => $index]);
        }
        return response()->json(['ok' => true]);
    }

    public function updateGeneral(\Illuminate\Http\Request $request)
    {
        $this->authorize('manage-settings');

        // Если передан только переключатель — сохраняем и выходим
        if ($request->has('lanbilling_enabled') && !$request->has('work_hours_start')) {
            SystemSetting::set('lanbilling_enabled', $request->boolean('lanbilling_enabled'));
            return back()->with('success', 'Настройки сохранены');
        }

        $data = $request->validate([
            'whitelist'             => 'sometimes|nullable|string|max:2000',
            'work_hours_start'      => 'required|date_format:H:i',
            'work_hours_end'        => 'required|date_format:H:i',
            'schedule_step_minutes' => 'required|integer|in:15,30,60',
            'attachment_ttl_days'   => 'required|integer|min:0',
            'work_days'             => 'required|array',
            'work_days.*'           => 'in:1,2,3,4,5,6,7',
            'login_captcha_attempts' => 'required|integer|min:1|max:10',
            'login_block_attempts'   => 'required|integer|min:2|max:20',
            'login_block_minutes'    => 'required|integer|in:15,30,60,120,1440',
            'user_inactivity_days'   => 'sometimes|required|integer|min:1|max:365',
        ]);

        $whitelist = array_key_exists('whitelist', $data)
            ? $this->normalizeSecurityWhitelist($data['whitelist'])
            : null;

        DB::transaction(function () use ($request, $data, $whitelist) {
            if ($request->has('lanbilling_enabled')) {
                SystemSetting::set('lanbilling_enabled', $request->boolean('lanbilling_enabled'));
            }
            SystemSetting::set('work_hours_start',      $data['work_hours_start']);
            SystemSetting::set('work_hours_end',        $data['work_hours_end']);
            SystemSetting::set('schedule_step_minutes', $data['schedule_step_minutes']);
            SystemSetting::set('attachment_ttl_days',   $data['attachment_ttl_days']);
            SystemSetting::set('work_days',             implode(',', $data['work_days']));
            SystemSetting::set('login_captcha_attempts', $data['login_captcha_attempts']);
            SystemSetting::set('login_block_attempts',   $data['login_block_attempts']);
            SystemSetting::set('login_block_minutes',    $data['login_block_minutes']);
            if (array_key_exists('user_inactivity_days', $data)) {
                SystemSetting::set('user_inactivity_days', $data['user_inactivity_days']);
            }
            SystemSetting::set('calls_show_session_icon', $request->boolean('calls_show_session_icon'));

            if ($whitelist !== null) {
                SystemSetting::set('login_ip_whitelist', $whitelist);
            }
        });

        return back()->with('success', 'Настройки сохранены');
    }

    // ── LANBilling ───────────────────────────────────────────────────

    public function lanbilling()
    {
        $this->authorize('manage-settings');
        return Inertia::render('Settings/Index', [
            'config' => [
                'url'   => config('lanbilling.url'),
                'login' => config('lanbilling.login'),
            ],
        ]);
    }

    public function updateLanbilling(Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'url'      => 'required|url',
            'login'    => 'required|string',
            'password' => 'nullable|string',
        ]);

        $this->setEnv('LANBILLING_URL',   $data['url']);
        $this->setEnv('LANBILLING_LOGIN', $data['login']);
        if (!empty($data['password'])) {
            $this->setEnv('LANBILLING_PASSWORD', $data['password']);
        }

        return back()->with('success', 'Настройки LANBilling сохранены');
    }

    private function setEnv(string $key, string $value): void
    {
        $path    = base_path('.env');
        $content = file_get_contents($path);
        $pattern = '/^' . preg_quote($key, '/') . '=.*/m';
        if (preg_match($pattern, $content)) {
            $content = preg_replace_callback($pattern, fn() => $key . '=' . $value, $content);
        } else {
            $content .= "\n{$key}={$value}";
        }
        file_put_contents($path, $content);
    }

    // ── Запросы услуг: список услуг ─────────────────────────────────

    public function updateServiceRequestServices(Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'services'   => 'required|array|min:1',
            'services.*' => 'required|string|max:100',
        ]);
        $services = array_values(array_filter(array_map('trim', $data['services'])));
        $json = json_encode($services, JSON_UNESCAPED_UNICODE);
        \DB::table('system_settings')->updateOrInsert(
            ['key' => 'service_request_services'],
            ['value' => $json, 'type' => 'json', 'updated_at' => now()]
        );
        \Illuminate\Support\Facades\Cache::forget('setting:service_request_services');
        return back()->with('success', 'Список услуг сохранён');
    }

    // ── Безопасность: журнал и блокировки ────────────────────────────

    public function securityData()
    {
        $this->authorize('manage-settings');

        $throttle = app(\App\Services\LoginThrottleService::class);

        $blocked  = $throttle->getBlockedIps()->map(fn($b) => [
            'id'            => $b->id,
            'ip'            => $b->ip,
            'auto_blocked'  => $b->auto_blocked,
            'blocked_until' => $b->blocked_until?->format('d.m.Y H:i'),
            'created_at'    => $b->created_at->format('d.m.Y H:i'),
        ]);

        $attempts = $throttle->getAttempts(300)->map(fn($a) => [
            'id'           => $a->id,
            'ip'           => $a->ip,
            'login'        => $a->login,
            'method'       => $a->method,
            'success'      => $a->success,
            'was_blocked'  => $a->was_blocked,
            'caused_block' => $a->caused_block,
            'created_at'   => $a->created_at->format('d.m.Y H:i:s'),
        ]);

        return response()->json([
            'blocked'   => $blocked,
            'attempts'  => $attempts,
            'whitelist' => $throttle->getWhitelistRaw(),
        ]);
    }

    public function unblockIp(\Illuminate\Http\Request $request)
    {
        $this->authorize('manage-settings');
        $request->validate(['ip' => 'required|ip']);

        app(\App\Services\LoginThrottleService::class)->unblock($request->input('ip'));

        return response()->json(['ok' => true]);
    }

    // Белый список сетей для логин-троттлинга (никогда не блокируются,
    // см. App\Services\LoginThrottleService) -- редактируется прямо из
    // той же модалки "Безопасность входа", что и список блокировок.
    public function updateSecurityWhitelist(\Illuminate\Http\Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate(['whitelist' => 'nullable|string|max:2000']);

        $whitelist = $this->normalizeSecurityWhitelist($data['whitelist'] ?? null);
        SystemSetting::set('login_ip_whitelist', $whitelist);

        return response()->json(['ok' => true, 'whitelist' => app(\App\Services\LoginThrottleService::class)->getWhitelistRaw()]);
    }

    private function normalizeSecurityWhitelist(?string $value): string
    {
        $throttle = app(\App\Services\LoginThrottleService::class);
        $lines = preg_split('/[\s,]+/', trim($value ?? ''), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($lines as $cidr) {
            if (!$throttle->isValidCidr($cidr)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'whitelist' => "Некорректный CIDR/IP: {$cidr}",
                ]);
            }
        }

        return implode("\n", $lines);
    }

    // ── Здоровье сервера ──────────────────────────────────────────────

    public function healthData(HealthReportService $service)
    {
        $this->authorize('manage-settings');

        $report = $service->collect();
        $report['anomalies'] = $service->evaluateAnomalies($report);

        return response()->json($report);
    }

    private function getServiceRequestServices(): array
    {
        $json = \Cache::remember('setting:service_request_services', 3600, fn () =>
            \DB::table('system_settings')->where('key', 'service_request_services')->value('value')
        );
        if (is_array($json)) return $json;
        return $json ? json_decode($json, true) : ['Реальный IP', 'IPTV'];
    }

}
