<?php

namespace App\Http\Controllers;

use App\Models\Act;
use App\Models\Brigade;
use App\Models\ConnectionRequest;
use App\Models\ConnectionRequestLog;
use App\Models\Material;
use App\Models\Promotion;
use App\Models\ReferralSource;
use App\Models\Department;
use App\Models\ServiceType;
use App\Models\SystemSetting;
use App\Models\Territory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ConnectionRequestController extends Controller
{
    public function index(Request $request)
    {
        $user            = $request->user();
        $userTerritories = $this->getUserTerritories($user);
        $canViewReports  = $user->can('manage-settings') || $user->hasPermission('reports.view');

        // ?territory= из URL проверяется на принадлежность зоне видимости
        // пользователя — раньше принимался как есть, вкладки самого
        // интерфейса такое значение не предложили бы, но URL можно
        // подменить вручную (2026-08-04).
        $territory = $request->get('territory') ?: null;
        if ($territory && !$userTerritories->pluck('id')->contains((int) $territory)) {
            $territory = null;
        }

        // Сортировка "по важности": требующие прозвона (needs_callback) --
        // наверх независимо от статуса (это горящее действие), закрытые
        // (выполнено, либо отклонено/отказ и прозвон уже не нужен) -- вниз, как
        // полностью завершённые. Остальное (ожидает/назначено) -- посередине,
        // внутри каждой группы сначала новые.
        // Основной список тоже скоупится по территориям (2026-08-04) — раньше
        // фильтровались только счётчики/выпадающий список, сам список заявок
        // на подключение был виден целиком любому пользователю.
        $query = ConnectionRequest::with(['assignee', 'creator.department:id,name,short_name,color,slug', 'materials', 'territory', 'brigade', 'serviceType', 'act', 'latestComment',
            'comments.user:id,name',
            'logs' => fn($logs) => $logs->select('id', 'connection_request_id', 'notes', 'action', 'user_id', 'created_at')
                ->selectRaw("JSON_EXTRACT(meta, '$.comment') AS is_comment"),
            'logs.user:id,name',
        ])
            // Заявки с сайта без территории -- "ничьи", видны всем операторам вне
            // обычного скоупа (пока оператор не проставит территорию), см. память
            // project-website-connection-intake. Как только территория выставлена --
            // заявка входит в обычный скоуп и это правило больше её не касается.
            ->when(!$user->isAdmin(), fn($q) => $q->where(function ($q2) use ($userTerritories) {
                $q2->whereIn('territory_id', $userTerritories->pluck('id'))
                   ->orWhereNull('territory_id');
            }))
            ->when($territory, fn($q) => $q->where('territory_id', $territory))
            ->when($request->boolean('trashed'), fn($q) => $q->onlyTrashed())
            ->orderByRaw("
                CASE
                    WHEN needs_callback = 1 THEN 0
                    WHEN territory_id IS NULL AND status = 'pending' THEN 0
                    WHEN status IN ('closed', 'rejected', 'cancelled') THEN 2
                    ELSE 1
                END
            ")
            ->latest();

        // Статус -- множественный выбор (чекбоксы на фронте), OR между
        // отмеченными вариантами. "Ожидает" разбит на два реальных подвида,
        // которые и так видны в UI отдельными бейджами (statusLabel()):
        // техвозможность ещё не оценена (feasibility пуст) vs оценена и
        // ждём прозвона абонента (feasibility проставлен, не важно каким).
        // "Переключение на PON" (kind=switch, бейдж ПЕРЕКЛ) сюда сознательно
        // НЕ включён (2026-10-14, был и убран) -- это независимое от статуса
        // поле, добавление его как ещё одного токена сюда путало: бейдж
        // показывается у заявки независимо от того, что отмечено в этом
        // фильтре. Фильтр по виду -- отдельный select "Вид" рядом.
        // Бэклинки из Дашборда (?status=pending) и отчёта "Выполнено работ"
        // (?status=closed) шлют старый одиночный параметр -- принимаем оба.
        $statusTokens = $request->input('statuses', []);
        if (!is_array($statusTokens)) {
            $statusTokens = [$statusTokens];
        }
        if (!$statusTokens && $request->filled('status')) {
            $statusTokens = [$request->status];
        }
        if ($statusTokens) {
            $query->where(function ($q) use ($statusTokens) {
                foreach ($statusTokens as $token) {
                    switch ($token) {
                        case 'pending_tech':
                            $q->orWhere(fn($q2) => $q2->where('status', 'pending')->whereNull('feasibility'));
                            break;
                        case 'pending_callback':
                            $q->orWhere(fn($q2) => $q2->where('status', 'pending')->whereNotNull('feasibility'));
                            break;
                        case 'pending':
                        case 'scheduled':
                        case 'rejected':
                        case 'cancelled':
                        case 'closed':
                            $q->orWhere('status', $token);
                            break;
                    }
                }
            });
        }
        if ($request->filled('service_type')) {
            $query->where('service_type_id', $request->service_type);
        }
        if ($request->filled('kind')) {
            $query->where('kind', $request->kind);
        }
        if ($request->filled('creator_department')) {
            $query->whereHas('creator', fn($c) => $c->where('department_id', $request->creator_department));
        }
        // Ссылки из отчёта "Выполнено работ" (2026-09-24): бригада и период закрытия

        if ($request->filled('brigade')) {
            $request->brigade === 'none'
                ? $query->whereNull('brigade_id')
                : $query->where('brigade_id', $request->brigade);
        }
        if ($request->filled('closed_from') || $request->filled('closed_to')) {
            $query->where('status', 'closed');
        }
        if ($request->filled('closed_from')) {
            $query->where(DB::raw(ConnectionRequest::COMPLETED_AT_SQL), '>=', $request->closed_from . ' 00:00:00');
        }
        if ($request->filled('closed_to')) {
            $query->where(DB::raw(ConnectionRequest::COMPLETED_AT_SQL), '<=', $request->closed_to . ' 23:59:59');
        }
        if ($request->filled('search')) {
            $s = '%' . $request->search . '%';
            $addressParts = preg_split('/[\s,]+/u', trim($request->search), -1, PREG_SPLIT_NO_EMPTY);
            $addressPattern = $addressParts ? '%' . implode('%', $addressParts) . '%' : $s;
            $query->where(function ($q) use ($s, $addressPattern) {
                $q->where('name', 'like', $s)
                  ->orWhere('phone', 'like', $s)
                  ->orWhere('number', 'like', $s)
                  ->orWhere('address_string', 'like', $addressPattern);
            });
        }

        $pendingByTerritory = ConnectionRequest::where('status', 'pending')
            ->whereIn('territory_id', $userTerritories->pluck('id'))
            ->selectRaw('territory_id, COUNT(*) as cnt')
            ->groupBy('territory_id')
            ->pluck('cnt', 'territory_id');

        $overdueByTerritory = ConnectionRequest::where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', today())
            ->whereIn('territory_id', $userTerritories->pluck('id'))
            ->selectRaw('territory_id, COUNT(*) as cnt')
            ->groupBy('territory_id')
            ->pluck('cnt', 'territory_id');

        // Заявки с сайта, ещё не разобранные оператором (без территории) -- не
        // входят ни в один territory_id, считаются отдельно, видны всем (см. память
        // project-website-connection-intake, заявка "ничья" до простановки территории).
        $newFromWebsite = ConnectionRequest::where('status', 'pending')
            ->whereNull('territory_id')
            ->count();

        return Inertia::render('ConnectionRequests/Index', [
            'requests'           => $query->paginate(50)->withQueryString(),
            'filters'            => $request->only(['status', 'statuses', 'search', 'territory', 'service_type', 'kind', 'trashed', 'brigade', 'closed_from', 'closed_to', 'creator_department']),
            'territories'        => $userTerritories->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values(),
            'brigades'           => Brigade::with(['territories:id,name', 'serviceTypes:id,name'])->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments'        => Department::orderBy('sort_order')->get(['id', 'name', 'slug']),
            'serviceTypes'       => ServiceType::active()->get(['id', 'name', 'color']),
            'selectedTerritory'  => $territory ? (int)$territory : null,
            'pendingByTerritory' => $pendingByTerritory,
            'totalPending'       => $pendingByTerritory->sum(),
            'overdueByTerritory' => $overdueByTerritory,
            'newFromWebsite'     => $newFromWebsite,
            'materialsCatalog'   => Material::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'unit', 'price']),
            'promotions'         => Promotion::active()->get(['id', 'name', 'price']),
            'referralSources'    => ReferralSource::orderBy('sort_order')->withCount('connectionRequests')->get()
                ->map(fn($r) => ['id' => $r->id, 'key' => $r->key, 'label' => $r->label, 'is_active' => $r->is_active, 'usage_count' => $r->connection_requests_count])
                ->values(),
            'canManageReferralSources' => $user->can('manage-settings'),
            'canViewReports'    => $canViewReports,
            'settings'           => [
                'work_hours_start'      => SystemSetting::get('work_hours_start', '09:00'),
                'work_hours_end'        => SystemSetting::get('work_hours_end', '17:00'),
                'schedule_step_minutes' => (int) SystemSetting::get('schedule_step_minutes', 30),
                'work_days'             => SystemSetting::get('work_days', '1,2,3,4,5'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100',
            'phone'          => ['required', 'string', 'max:30', 'regex:/^\+?[0-9\s\-\(\)]{10,30}$/'],
            'address_string' => 'required|string|max:255',
            'description'    => 'nullable|string|max:2000',
            'territory_id'   => 'required|exists:territories,id',
            // Акт по заявке жёстко привязан к бригаде (ресурсы, отчётность) —
            // см. память project-acts-feature, "Заявки на подключение".
            'brigade_id'     => 'required|exists:brigades,id',
            // Участок (тип услуги) — выбирается один раз здесь и используется
            // при закрытии для номера акта (in-/cn-) вместо повторного вопроса.
            'service_type_id' => 'required|exists:service_types,id',
            'kind'            => 'nullable|in:connection,switch',
            'referral_source' => 'required|in:' . implode(',', ReferralSource::where('is_active', true)->pluck('key')->all()),
        ], [
            'phone.regex' => 'Телефон должен содержать только цифры (похоже, в поле вставлен не номер телефона)',
        ]);
        $data['created_by'] = $request->user()->id;
        $data['status']     = 'pending';
        $data['kind']       = $data['kind'] ?? 'connection';

        $req = ConnectionRequest::create($data);
        $this->logEvent($req, $request->user()->id, 'created');

        return back()->with('success', 'Заявка на подключение создана');
    }

    public function update(Request $request, ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        // Закрытые/отклонённые/отказные заявки — финальное состояние, редактированию
        // не подлежат (см. память проекта, project-connection-feasibility).
        // Забытые материалы к уже выполненной заявке добавляются отдельным
        // путём — addAct() ниже, а не через этот метод.
        if (in_array($connectionRequest->status, ['closed', 'rejected', 'cancelled'])) {
            return back()->withErrors([
                'status' => 'Закрытые, отклонённые и отказные заявки редактированию не подлежат.',
            ])->withInput();
        }

        $data = $request->validate([
            'name'           => 'sometimes|required|string|max:100',
            'phone'          => ['sometimes', 'required', 'string', 'max:30', 'regex:/^\+?[0-9\s\-\(\)]{10,30}$/'],
            'address_string' => 'sometimes|required|string|max:255',
            'description'    => 'nullable|string|max:2000',
            'status'         => 'sometimes|in:pending,scheduled,rejected,closed',
            'kind'           => 'sometimes|in:connection,switch',
            'scheduled_at'   => 'nullable|date',
            'notes'          => 'nullable|string|max:2000',
            'territory_id'   => 'nullable|exists:territories,id',
            'brigade_id'     => 'nullable|exists:brigades,id',
            'service_type_id' => 'nullable|exists:service_types,id',
            // Корректировка оператором, если изначально задан неверно -- само
            // поле при создании уже required, здесь только правка.
            'referral_source' => 'sometimes|nullable|in:' . implode(',', ReferralSource::pluck('key')->all()),
        ], [
            'phone.regex' => 'Телефон должен содержать только цифры (похоже, в поле вставлен не номер телефона)',
        ]);

        if (isset($data['status'])) {
            // needs_callback/"Прозвонил" -- целиком история про ответ монтажника
            // "Невозможно" (см. feasibility() ниже). Прямое "Отклонить" оператором
            // (минуя монтажника) этот флаг не трогает -- иначе телефон в меню
            // повиснет без кнопки, которой его снять (после rejected кнопки
            // "Прозвонил" в интерфейсе больше нет, см. Index.vue).
            $data['needs_callback'] = false;
        }

        // Дату можно назначать только после того, как монтажник подтвердил
        // техническую возможность подключения -- иначе оператор рискует
        // пообещать клиенту дату раньше, чем известно, возможно ли вообще
        // подключить (см. память проекта, project-connection-feasibility).
        // Прямое отклонение (Отклонить) оператором -- по-прежнему без гейта,
        // это отдельный, независимый путь.
        $effectiveKind = $data['kind'] ?? $connectionRequest->kind;
        if (($data['status'] ?? null) === 'scheduled'
            && $connectionRequest->feasibility !== 'possible'
            && $effectiveKind !== 'switch') {
            return back()->withErrors([
                'status' => 'Сначала нужен ответ монтажника: возможно ли подключение.',
            ])->withInput();
        }

        // Дата обязательна при переводе в "Назначено" -- без неё заявка
        // повисает "назначенной" без даты: не видна в календаре/просрочках,
        // никак не найти (живой баг 2026-09-03, заявка #183).
        if (($data['status'] ?? null) === 'scheduled'
            && empty($data['scheduled_at'])
            && !$connectionRequest->scheduled_at) {
            return back()->withErrors([
                'scheduled_at' => 'Укажите дату подключения — без неё заявку нельзя назначить.',
            ])->withInput();
        }

        $oldStatus      = $connectionRequest->status;
        $oldScheduledAt = $connectionRequest->scheduled_at;
        // Отдельный, читаемый дифф по изменённым полям -- для истории ("Данные
        // изменены" иначе ничего не говорит о том, ЧТО именно поменяли, в отличие
        // от статуса/даты, у которых уже есть собственные action/meta ниже).
        $changes = $this->fieldChanges($connectionRequest, $data);
        $connectionRequest->update($data);

        // Номер присваивается один раз, при первом переводе в "Назначено" --
        // монтажник получает его сразу, ещё до выезда, чтобы вписать в бумажный
        // акт на месте, не дожидаясь закрытия заявки в системе. При закрытии
        // (close()/addAct() ниже) этот же номер становится номером самого Act.
        // См. ConnectionRequest::assignNumber().
        if ($connectionRequest->status === 'scheduled' && !$connectionRequest->number) {
            DB::transaction(fn() => $connectionRequest->assignNumber());
        }

        $scheduledAtChanged = isset($data['scheduled_at'])
            && optional($oldScheduledAt)->format('Y-m-d H:i:s') !== \Carbon\Carbon::parse($data['scheduled_at'])->format('Y-m-d H:i:s');

        if (isset($data['status']) && $data['status'] !== $oldStatus) {
            $notes = $data['notes'] ?? null;
            $meta  = [];
            if (isset($data['scheduled_at'])) {
                $meta['scheduled_at'] = $data['scheduled_at'];
                // Старую дату показываем только если она реально была -- при
                // первом назначении (не переносе) её ещё нет, сравнивать не с чем.
                if ($oldScheduledAt) $meta['scheduled_at_old'] = $oldScheduledAt;
            }
            if ($changes) $meta['changes'] = $changes;
            $this->logEvent($connectionRequest, $request->user()->id, $data['status'], $notes, $meta ?: null);
        } elseif ($scheduledAtChanged) {
            $meta = ['scheduled_at' => $data['scheduled_at']];
            if ($oldScheduledAt) $meta['scheduled_at_old'] = $oldScheduledAt;
            if ($changes) $meta['changes'] = $changes;
            $this->logEvent($connectionRequest, $request->user()->id, 'scheduled', $data['notes'] ?? null, $meta);
        } elseif ($changes) {
            $this->logEvent($connectionRequest, $request->user()->id, 'edited', null, ['changes' => $changes]);
        } else {
            $this->logEvent($connectionRequest, $request->user()->id, 'edited');
        }

        // Монтажнику бригады -- уведомление (Telegram/MAX/push), когда дату
        // назначили впервые или перенесли (не при каждом редактировании).
        if ($connectionRequest->status === 'scheduled'
            && (($data['status'] ?? null) === 'scheduled' || $scheduledAtChanged)) {
            dispatch(function () use ($connectionRequest) {
                \App\Notifications\ConnectionScheduledNotification::dispatch(
                    $connectionRequest->fresh(['brigade.members.role', 'serviceType'])
                );
            })->afterResponse();
        }

        return back()->with('success', 'Заявка обновлена');
    }

    /**
     * Материалы теперь формируют полноценный Акт (Act + ActMaterial + ActHistory,
     * тот же workflow согласования Бригадир -> ПЭО/Логистика -> Абонотдел, что и
     * у заявок), а не пишутся на connection_request напрямую и не под свободный
     * текстовый "номер акта" — см. память project-acts-feature, "Заявки на
     * подключение". Act.type всегда 'regular' (репейр-акты сюда не относятся,
     * это всегда новое подключение) — участок (тип услуги) влияет только на
     * префикс номера акта (in-/cn-) и теперь берётся из самой заявки
     * (service_type_id, выбирается при создании), а не спрашивается заново здесь.
     *
     * Номер акта к этому моменту почти всегда уже есть (ConnectionRequest::number,
     * присвоенный при назначении даты, см. update() выше) — здесь он просто
     * копируется в Act. assignNumber() вызывается только как подстраховка для
     * старых/нетипичных заявок, у которых своего номера по какой-то причине
     * не оказалось (например, закрытых без промежуточного "Назначено").
     */
    public function close(Request $request, ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        $request->validate([
            'notes'                    => 'nullable|string|max:2000',
            'materials'               => 'nullable|array',
            'materials.*.material_id' => 'required_with:materials.*|integer|exists:materials,id',
            'materials.*.quantity'    => 'required_with:materials.*|numeric|min:0.01',
            // Акция — фиксированная цена абонента, отдельно от реальной стоимости
            // материалов (та по-прежнему идёт в Логистику как есть) — см. память
            // project-acts-feature, "Акции по подключениям".
            'promotion_id'             => [
                'nullable', 'integer', 'exists:promotions,id',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && empty($request->input('materials'))) {
                        $fail('Акция применяется только вместе с материалами (нужен акт).');
                    }
                },
            ],
        ]);

        if (!empty($request->materials) && !$connectionRequest->service_type_id) {
            return back()->withErrors([
                'service_type_id' => 'У заявки не указан участок (тип услуги) — укажите его в редактировании заявки перед закрытием с материалами.',
            ])->withInput();
        }

        $actNumber = null;
        $promotion = $request->filled('promotion_id') ? Promotion::find($request->promotion_id) : null;

        // attempts=3: см. Act::createWithGeneratedNumber() — конкурентное закрытие
        // с тем же префиксом номера акта может словить deadlock на lockForUpdate(),
        // Laravel в этом случае полностью переиграет транзакцию.
        DB::transaction(function () use ($connectionRequest, $request, $promotion, &$actNumber) {
            $connectionRequest->update([
                'status'         => 'closed',
                'notes'          => $request->notes,
                'needs_callback' => false,
            ]);

            if (!empty($request->materials)) {
                if (!$connectionRequest->number) {
                    $connectionRequest->assignNumber();
                }

                $act = Act::createWithGeneratedNumber([
                    'connection_request_id' => $connectionRequest->id,
                    'type'                  => 'regular',
                    'status'                => 'pending_foreman',
                    'created_by'            => $request->user()->id,
                    // Снапшот на момент закрытия (как price_at_time у ActMaterial) —
                    // будущее изменение цены акции в справочнике не переписывает
                    // задним числом уже закрытые акты.
                    'promotion_id'    => $promotion?->id,
                    'promotion_name'  => $promotion?->name,
                    'promotion_price' => $promotion?->price,
                ], fn() => $connectionRequest->number);
                $actNumber = $act->number;

                foreach ($request->materials as $item) {
                    $material = Material::find($item['material_id']);
                    if (!$material) continue;
                    $act->materials()->create([
                        'material_id'   => $material->id,
                        'material_name' => $material->name,
                        'material_code' => $material->code,
                        'material_unit' => $material->unit,
                        'price_at_time' => $material->price,
                        'quantity'      => $item['quantity'],
                        'created_by'    => $request->user()->id,
                    ]);
                }

                $act->history()->create([
                    'user_id' => $request->user()->id,
                    'action'  => 'created',
                ]);
            }
        }, 3);

        $this->logEvent($connectionRequest, $request->user()->id, 'closed',
            $request->notes,
            $actNumber ? ['act_number' => $actNumber] : null);

        return back()->with('success', 'Подключение выполнено');
    }

    /**
     * Забытые материалы к уже выполненной заявке -- заявку закрыли без акта
     * (материалы не добавили: забыли, поспешили), а материалы и финансы всё
     * равно нужно учитывать. Только бригадир этой бригады (или admin как
     * подстраховка, тот же паттерн, что и ActPolicy::foremanReview) может
     * задним числом создать акт -- и только если акта у заявки ещё нет
     * вообще (если акт уже есть, но материалы забыли в нём самом, это
     * ActPolicy::editMaterials, отдельный, уже существующий путь, пока акт
     * не утверждён). Созданный акт идёт по обычному циклу согласования
     * (pending_foreman -> ...), включая самоутверждение тем же бригадиром --
     * см. память project-connection-feasibility, это осознанно разрешено.
     *
     * Номер (см. close() выше) к этому моменту почти всегда уже есть на самой
     * заявке — assignNumber() здесь тоже чисто подстраховка.
     */
    public function addAct(Request $request, ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        abort_unless($connectionRequest->status === 'closed', 422, 'Акт можно добавить только к выполненной заявке.');
        abort_if($connectionRequest->act()->exists(), 422, 'У заявки уже есть акт.');
        abort_unless(
            $request->user()->isAdmin()
                || ($request->user()->isForeman() && $request->user()->brigades->pluck('id')->contains($connectionRequest->brigade_id)),
            403,
            'Добавить акт задним числом может только бригадир этой бригады.'
        );

        $request->validate([
            'materials'                => 'required|array|min:1',
            'materials.*.material_id'  => 'required|integer|exists:materials,id',
            'materials.*.quantity'     => 'required|numeric|min:0.01',
            'promotion_id'             => 'nullable|integer|exists:promotions,id',
        ]);

        if (!$connectionRequest->service_type_id) {
            return back()->withErrors([
                'service_type_id' => 'У заявки не указан участок (тип услуги) — сначала укажите его.',
            ])->withInput();
        }

        $promotion = $request->filled('promotion_id') ? Promotion::find($request->promotion_id) : null;
        $actNumber = null;

        DB::transaction(function () use ($connectionRequest, $request, $promotion, &$actNumber) {
            if (!$connectionRequest->number) {
                $connectionRequest->assignNumber();
            }

            $act = Act::createWithGeneratedNumber([
                'connection_request_id' => $connectionRequest->id,
                'type'                  => 'regular',
                'status'                => 'pending_foreman',
                'created_by'            => $request->user()->id,
                'promotion_id'    => $promotion?->id,
                'promotion_name'  => $promotion?->name,
                'promotion_price' => $promotion?->price,
            ], fn() => $connectionRequest->number);
            $actNumber = $act->number;

            foreach ($request->materials as $item) {
                $material = Material::find($item['material_id']);
                if (!$material) continue;
                $act->materials()->create([
                    'material_id'   => $material->id,
                    'material_name' => $material->name,
                    'material_code' => $material->code,
                    'material_unit' => $material->unit,
                    'price_at_time' => $material->price,
                    'quantity'      => $item['quantity'],
                    'created_by'    => $request->user()->id,
                ]);
            }

            $act->history()->create([
                'user_id' => $request->user()->id,
                'action'  => 'created',
            ]);
        }, 3);

        $this->logEvent($connectionRequest, $request->user()->id, 'act_added_retroactively',
            'Акт добавлен задним числом (материалы забыли учесть при закрытии)',
            ['act_number' => $actNumber]);

        return back()->with('success', 'Акт создан');
    }

    public function markCalled(ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        $data = ['needs_callback' => false];

        // Прозвон после ответа монтажника "Невозможно" -- это звонок клиенту
        // с отказом, поэтому сразу переводим заявку в rejected (без отдельного
        // клика "Отклонить"). Если needs_callback был выставлен по другой
        // причине (например при назначении даты) -- просто сбрасываем флаг.
        if ($connectionRequest->feasibility === 'impossible' && $connectionRequest->status === 'pending') {
            $data['status'] = 'rejected';
        }

        $connectionRequest->update($data);
        $this->logEvent($connectionRequest, request()->user()->id, 'called_back');
        if (($data['status'] ?? null) === 'rejected') {
            $this->logEvent($connectionRequest, request()->user()->id, 'rejected', 'Автоматически отклонено после прозвона (монтажник: невозможно)');
        }
        return back()->with('success', 'Отмечено: прозвонили');
    }

    /**
     * Ответ монтажника на вопрос "возможно ли подключение" -- новый
     * обязательный шаг между созданием заявки и назначением даты
     * (см. память проекта, project-connection-feasibility).
     */
    public function feasibility(Request $request, ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        // Бригадир исходно не был сюда включён (см. память проекта,
        // project-connection-feasibility, план был "любой монтажник бригады") --
        // но бригадир так же полноценно отвечает за техвозможность своей
        // бригады и уже утверждает акты/добавляет их задним числом, так что
        // отсутствие доступа у него было пробелом, а не сознательным
        // ограничением. Обнаружено 2026-07-27: монтажник ошибочно ответил на
        // чужую заявку, вернул в pending, а бригадир той же бригады не смог
        // ответить повторно -- "нет доступа".
        abort_unless(
            $request->user()->isTechnician() || $request->user()->isForeman()
                || $request->user()->isAdmin() || $request->user()->isHeadSupport(),
            403,
            'Ответить может только монтажник или бригадир.'
        );

        // Заявка с сайта без территории -- оператор ещё не разобрал, монтажнику
        // отвечать рано (см. память project-website-connection-intake).
        abort_if(!$connectionRequest->territory_id, 422, 'Сначала нужно указать территорию заявки.');

        $data = $request->validate([
            'answer'  => 'required|in:possible,impossible',
            'comment' => 'nullable|string|max:2000',
        ]);

        // Оба ответа монтажника требуют звонка клиенту -- либо согласовать
        // дату (possible), либо сообщить об отказе (impossible) -- поэтому
        // needs_callback (телефон в меню) загорается в любом случае.
        $update = [
            'feasibility'         => $data['answer'],
            'feasibility_comment' => $data['comment'] ?? null,
            'feasibility_by'      => $request->user()->id,
            'feasibility_at'      => now(),
            'needs_callback'      => true,
        ];

        $connectionRequest->update($update);
        $this->logEvent(
            $connectionRequest, $request->user()->id,
            $data['answer'] === 'possible' ? 'feasibility_possible' : 'feasibility_impossible',
            $data['comment'] ?? null
        );

        return back()->with('success', 'Ответ сохранён');
    }

    /**
     * Отказ абонента -- он сам передумал уже после того, как оставил заявку
     * (в отличие от "rejected", который отражает решение оператора/монтажника,
     * например техническую невозможность). Отдельный статус и отдельный лог,
     * чтобы это различие не терялось при разборе истории/отчётах.
     */
    public function cancel(Request $request, ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        abort_if(
            in_array($connectionRequest->status, ['closed', 'rejected', 'cancelled']),
            422,
            'Заявка уже в финальном статусе.'
        );

        $data = $request->validate([
            'comment' => 'nullable|string|max:2000',
        ]);

        $connectionRequest->update([
            'status'         => 'cancelled',
            'notes'          => $data['comment'] ?? $connectionRequest->notes,
            'needs_callback' => false,
        ]);

        $this->logEvent($connectionRequest, $request->user()->id, 'cancelled', $data['comment'] ?? null);

        return back()->with('success', 'Заявка отмечена как «Отказ»');
    }

    public function destroy(Request $request, ConnectionRequest $connectionRequest)
    {
        $this->authorize('view', $connectionRequest);

        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        // Мягкое удаление (SoftDeletes) -- запись остаётся в БД и в логе,
        // просто пропадает из списка по умолчанию (см. index(), фильтр
        // trashed). Не путать со статусом rejected/cancelled -- это отдельный,
        // независимый механизм административной чистки (дубли, брак),
        // см. память проекта, project-connection-feasibility.
        $this->logEvent($connectionRequest, $request->user()->id, 'deleted', $data['reason'] ?? null);
        $connectionRequest->delete();

        return back()->with('success', 'Заявка удалена');
    }

    public function detail($id)
    {
        $connectionRequest = ConnectionRequest::withTrashed()->findOrFail($id);
        $this->authorize('view', $connectionRequest);
        $connectionRequest->load(['creator', 'assignee', 'territory', 'brigade', 'serviceType', 'materials', 'logs.user', 'comments.user:id,name', 'act.materials', 'act.promotion']);

        // Звонки абонента по номеру -- тот же принцип, что и в TicketController::show()
        // (сравнение по последним 7 цифрам, т.к. формат номера из заявки/АТС
        // не всегда совпадает дословно). Показываем только первые 3 -- это
        // справочный блок в модалке заявки, а не полная история звонков (она есть
        // в Журнале звонков по этому номеру).
        $recentCalls = [];
        if ($connectionRequest->phone) {
            $suffix = substr(preg_replace('/\D/', '', $connectionRequest->phone), -7);
            if ($suffix) {
                $recentCalls = \App\Models\Call::where('phone', 'like', "%{$suffix}")
                    ->latest('called_at')
                    ->take(3)
                    ->get(['id', 'phone', 'called_at', 'lanbilling_blocked', 'operator_ext', 'queue_status', 'recording_path'])
                    ->map(function ($c) {
                        return [
                            'id'             => $c->id,
                            'phone'          => $c->phone,
                            'called_at'      => $c->called_at,
                            'operator_ext'   => $c->operator_ext,
                            'queue_status'   => $c->queue_status,
                            'recording_path' => $c->recording_path,
                            'status_label'   => \App\Models\IvrLog::$blockedLabels[$c->lanbilling_blocked]
                                ?? ($c->lanbilling_blocked === null ? 'Неизвестно' : "Код {$c->lanbilling_blocked}"),
                            'status_color'   => $c->lanbilling_blocked === null ? '#94a3b8' : ($c->lanbilling_blocked === 0 ? '#16a34a' : '#dc2626'),
                        ];
                    });
            }
        }

        $data = $connectionRequest->toArray();
        $data['recent_calls']          = $recentCalls;
        $data['can_access_recordings'] = request()->user()->canAccessCallRecordings()
            || app(\App\Services\LoginThrottleService::class)->isWhitelisted(request()->ip());

        return response()->json($data);
    }

    public function addComment(Request $request, ConnectionRequest $connectionRequest): \Illuminate\Http\JsonResponse
    {
        $this->authorize('view', $connectionRequest);
        $data = $request->validate(['body' => 'required|string|max:2000']);
        $comment = $connectionRequest->comments()->create(['user_id' => $request->user()->id, 'notes' => trim($data['body'])]);

        return response()->json($comment->load('user:id,name'), 201);
    }

    private function logEvent(ConnectionRequest $req, ?int $userId, string $action, ?string $notes = null, ?array $meta = null): void
    {
        ConnectionRequestLog::create([
            'connection_request_id' => $req->id,
            'user_id' => $userId,
            'action'  => $action,
            'notes'   => $notes,
            'meta'    => $meta,
        ]);
    }

    // Статус и дата подключения отражаются своим собственным action/meta
    // (scheduled/rejected/... выше) -- здесь только остальные поля, чтобы не
    // дублировать то, что уже читаемо показано иначе.
    private function fieldChanges(ConnectionRequest $req, array $data): array
    {
        $labels = [
            'name'            => 'Имя клиента',
            'phone'           => 'Телефон',
            'address_string'  => 'Адрес',
            'description'     => 'Описание',
            'kind'            => 'Вид',
            'notes'           => 'Примечания',
            'territory_id'    => 'Территория',
            'brigade_id'      => 'Бригада',
            'service_type_id' => 'Участок',
            'referral_source' => 'Откуда узнали',
        ];

        $changes = [];
        foreach ($data as $field => $newValue) {
            if (!isset($labels[$field])) continue;
            $oldValue = $req->getAttribute($field);
            if ((string) $oldValue === (string) $newValue) continue;

            $changes[] = [
                'field' => $labels[$field],
                'old'   => $this->resolveLogValue($field, $oldValue),
                'new'   => $this->resolveLogValue($field, $newValue),
            ];
        }
        return $changes;
    }

    private function resolveLogValue(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        return match ($field) {
            'territory_id'    => Territory::find($value)?->name ?? (string) $value,
            'brigade_id'      => Brigade::find($value)?->name ?? (string) $value,
            'service_type_id' => ServiceType::find($value)?->name ?? (string) $value,
            'referral_source' => ReferralSource::where('key', $value)->value('label') ?? (string) $value,
            'kind'            => $value === 'switch' ? 'Переключение на PON' : 'Подключение',
            default           => (string) $value,
        };
    }

    // Единая формула видимости по территориям (2026-08-04) — territoryScopeIds()
    // для всех, кроме admin. Раньше при пустом итоговом списке территорий
    // код молча откатывался на "показать вообще все территории" (та же
    // дыра, что уже находили и чинили в Заявках/Актах/Адресах/Дашборде
    // 2026-08-04) — теперь пустой список так и остаётся пустым.
    private function getUserTerritories($user)
    {
        if ($user->isAdmin()) {
            return Territory::orderBy('sort_order')->orderBy('name')->get();
        }
        $ids = $user->territoryScopeIds();
        return Territory::whereIn('id', $ids)->orderBy('sort_order')->orderBy('name')->get();
    }
}
