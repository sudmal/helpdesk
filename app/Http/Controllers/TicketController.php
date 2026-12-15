<?php

namespace App\Http\Controllers;

use App\Models\{Ticket, TicketType, TicketStatus, Brigade, Address, User, ServiceType, SystemSetting, Department};
use App\Services\TicketService;
use App\Http\Requests\{StoreTicketRequest, UpdateTicketRequest, AddCommentRequest};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function __construct(private TicketService $ticketService) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Ticket::class);
        $sort    = in_array($request->sort, ['number','created_at','scheduled_at','status_id','priority']) ? $request->sort : 'created_at';
        $sortDir = in_array($request->sortDir, ['asc','desc']) ? $request->sortDir : 'desc';

        $user = auth()->user();

        // Единая формула видимости по территориям (2026-08-04) — одна и та
        // же для ВСЕХ ролей, кроме admin (у него отдельный хардкод-байпас,
        // единственная реальная особая роль по прямому решению пользователя):
        // User::territoryScopeIds() = территории бригад пользователя ∪ его
        // личные территории (Настройки → Пользователи). Оператор ТП/
        // Начальник ТП/ПЭО/Логистика формально проходят через эту же
        // формулу, но у них ВСЕ территории проставлены в данных (бэкфилл +
        // автосинк новых территорий, см. TerritoryController::store()) —
        // поэтому они тоже видят всё, но через данные, а не через код.
        // Абонотдел — личные территории без бригады (скоуп сам собой уже,
        // никакого спецкейса не требуется). Пустой итоговый список территорий
        // (бригадир/монтажник без бригады и личных территорий) → 0 заявок,
        // не «видно всё» — это отдельно исправленный баг, найден 2026-08-04.
        $scopeToTerritory = !$user->isAdmin();
        $userTerritories  = $scopeToTerritory ? $user->territoryScopeIds() : collect();

        $nonFinalStatusIds = Cache::remember('ts_non_final_ids', 3600,
            fn() => \App\Models\TicketStatus::where('is_final', false)->pluck('id'));
        $closedStatusId = Cache::remember('ts_closed_id', 3600,
            fn() => \App\Models\TicketStatus::where('slug', 'closed')->value('id'));

        $tickets = Ticket::with(['address', 'type', 'serviceType', 'status', 'brigade', 'creator.department:id,name,short_name,color,slug', 'assignee', 'closedBy:id,name', 'act:id,ticket_id,number'])
            ->withCount(['comments', 'attachments'])
            ->when($scopeToTerritory, fn($q) =>
                $q->whereHas('address', fn($a) => $a->whereIn('territory_id', $userTerritories))
            )
            ->when($request->search, fn($q) => $q->search($request->search))
            ->when($request->status, fn($q) => $q->where('status_id', $request->status))
            // type может быть списком через запятую ("3,8") -- слияние похожих типов
            // в отчёте "Выполнено работ" (2026-09-28), см. ReportsController::worksDoneData.
            ->when($request->type,   fn($q) => $q->whereIn('type_id', explode(',', (string) $request->type)))
            ->when($request->brigade,      fn($q) => $request->brigade === 'none' ? $q->whereNull('brigade_id') : $q->where('brigade_id', $request->brigade))
            ->when($request->creator_department, fn($q) => $q->whereHas('creator', fn($c) => $c->where('department_id', $request->creator_department)))
            // Период закрытия (2026-09-24) -- ссылки из отчёта "Выполнено работ"
            ->when($request->closed_from, fn($q) => $q->where('closed_at', '>=', $request->closed_from))
            ->when($request->closed_to,   fn($q) => $q->where('closed_at', '<=', $request->closed_to . ' 23:59:59'))
            ->when($request->service_type, fn($q) => $q->where('service_type_id', $request->service_type))
            ->when($request->overdue, fn($q) => $q->whereIn('status_id', $nonFinalStatusIds)
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '<', today()))
            ->when($request->priority, fn($q) => $q->where('priority', $request->priority))
            ->when($request->date_from, fn($q) => $q->where('scheduled_at', '>=', $request->date_from))
            ->when($request->date_to,   fn($q) => $q->where('scheduled_at', '<=', $request->date_to . ' 23:59:59'))
->when($request->input('closed_today'), function ($q) use ($request) {
                $q->where('status_id', $closedStatusId)->whereDate('closed_at', today());
                if ($request->input('closed_today') === 'auto') {
                    $q->where('close_notes', 'LIKE', '%просрочено%');
                } elseif ($request->input('closed_today') === 'manual') {
                    $q->where(function ($sub) {
                        $sub->whereNull('close_notes')
                            ->orWhere('close_notes', 'NOT LIKE', '%просрочено%');
                    });
                }
            })
            ->when($request->input('address_id'), function ($q) use ($request) {
                $q->where('address_id', $request->input('address_id'));
            })
            ->when($request->input('city') || $request->input('street') || $request->input('building'), function ($q) use ($request) {
                $q->whereHas('address', function ($a) use ($request) {
                    if ($request->input('city'))     $a->where('city',     $request->input('city'));
                    if ($request->input('street'))   $a->where('street',   $request->input('street'));
                    if ($request->input('building')) $a->where('building', $request->input('building'));
                });
            })
            ->when($request->input('apartment'), function ($q) use ($request) {
                $apt = $request->input('apartment');
                $q->where(function ($sub) use ($apt) {
                    $sub->where('apartment', $apt)
                        ->orWhereHas('address', fn($a) => $a->where('apartment', $apt));
                });
            })

            ->orderBy($sort, $sortDir)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Tickets/Index', [
            'tickets'  => $tickets,
            'filters'  => $request->only(['search', 'status', 'type', 'brigade', 'priority', 'date_from', 'date_to', 'address_id', 'city', 'street', 'building', 'apartment', 'service_type', 'overdue', 'closed_today', 'closed_from', 'closed_to', 'sort', 'sortDir', 'creator_department']),
            'addressFilterLabel' => $request->address_id ? \App\Models\Address::find($request->address_id)?->full_address : null,
            'statuses' => TicketStatus::active()->get(['id', 'name', 'color', 'slug']),
            'types'    => TicketType::active()->get(['id', 'name', 'color']),
            'brigades'     => Brigade::orderBy('name')->get(['id', 'name']),
            'departments'  => Department::orderBy('sort_order')->get(['id', 'name', 'slug']),
            'serviceTypes' => \App\Models\ServiceType::active()->get(['id', 'name', 'color']),
            'overdueCount' => Cache::remember('overdue_count', 60, fn() =>
                Ticket::whereIn('status_id', $nonFinalStatusIds)
                    ->whereNotNull('scheduled_at')
                    ->where('scheduled_at', '<', today())
                    ->count()),
            'canCreate' => $user->can('create', Ticket::class),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Ticket::class);

        // Если передан address_id — подгружаем адрес и историю заявок по нему.
        // Ищем не только по этому address_id, а по всему дому (город+дом строго,
        // улица — с нормализацией префикса, см. Address::normalizeStreet) — тот
        // же дом мог попасть в addresses несколькими записями из разных исходных
        // учётных систем (см. TicketController::show).
        $address = null;
        $addressHistory = [];
        if ($request->address_id) {
            $address = Address::with('territory')->find($request->address_id);
            $sameBuildingAddressIds = [$request->address_id];
            if ($address) {
                $streetNorm = Address::normalizeStreet($address->street);
                $sameBuildingAddressIds = Address::where('city', $address->city)
                    ->where('building', $address->building)
                    ->get(['id', 'street'])
                    ->filter(fn($a) => Address::normalizeStreet($a->street) === $streetNorm)
                    ->pluck('id');
            }
            $addressHistory = Ticket::with(['type', 'status', 'creator'])
                ->whereIn('address_id', $sameBuildingAddressIds)
                ->when($request->apartment, fn($q) => $q->where('apartment', $request->apartment))
                ->latest()
                ->take(50)
                ->get();
        }

        return Inertia::render('Tickets/Create', [
            'types'        => TicketType::active()->selectable()->get(['id', 'name', 'color']),
            'serviceTypes' => ServiceType::active()->get(['id', 'name', 'color']),
            'statuses'     => TicketStatus::active()->get(['id', 'name', 'color', 'slug']),
            'brigades'     => Brigade::with(['territories', 'serviceTypes'])->where('is_active', true)->orderBy('name')->get(),
            'address'      => $address,
            'addressHistory' => $addressHistory,
            'initialPhone'    => $request->input('phone', ''),
            'initialApartment' => $request->input('apartment', ''),
'territories'  => \App\Models\Territory::orderBy('name')->get(['id', 'name']),
            'lanbillingEnabled' => (bool) \App\Models\SystemSetting::get('lanbilling_enabled', true),
            'settings'     => [
                'work_hours_start'      => SystemSetting::get('work_hours_start', '09:00'),
                'work_hours_end'        => SystemSetting::get('work_hours_end', '17:00'),
                'schedule_step_minutes' => SystemSetting::get('schedule_step_minutes', 30),
                'work_days'             => SystemSetting::get('work_days', '1,2,3,4,5'),
            ],
        ]);
    }

    public function store(StoreTicketRequest $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validated();

        // Защита от случайного дубля (двойной клик по "Создать") -- тот же
        // адрес+телефон, открытая (не финальная) заявка, созданная только
        // что. Каждая заявка при этом остаётся полностью независимой сущностью
        // (свои комментарии/акты/история/переносы строго по своему ID) --
        // здесь только предотвращаем появление ВТОРОЙ такой заявки, никакого
        // связывания/слияния данных между ними нет и не будет.
        if (!empty($validated['address_id'])) {
            $duplicate = Ticket::where('address_id', $validated['address_id'])
                ->when(!empty($validated['phone']), fn($q) => $q->where('phone', $validated['phone']))
                ->whereHas('status', fn($s) => $s->where('is_final', false))
                ->where('created_at', '>=', now()->subMinutes(3))
                ->latest()
                ->first();
            if ($duplicate) {
                return back()->withErrors([
                    'address_id' => "Похоже на дубль: заявка {$duplicate->number} по этому адресу и телефону уже создана только что.",
                ])->withInput();
            }
        }

        // Проверка занятости временного слота
        $conflict = $this->ticketService->checkSlotConflict($validated);
        if ($conflict) {
            return back()->withErrors(['scheduled_at' => $conflict])->withInput();
        }

        $ticket = $this->ticketService->create($validated, auth()->user());

        // Сохраняем вложения если есть
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $this->ticketService->storeAttachment($ticket, $file, auth()->user(), 'attachment');
            }
        }

        return redirect()->route('tickets.show', $ticket)->with('success', 'Заявка создана');
    }

    public function show(Ticket $ticket): Response
    {
        $this->authorize('view', $ticket);

        $ticket->load([
            'address.territory',
            'type', 'serviceType', 'status', 'brigade.members', 'creator', 'assignee',
            'comments.author', 'comments.attachments',
            'attachments.uploader',
            'act.materials', 'act.history.user',
            'history.user',
            'closedBy',
        ]);
        $ticket->append('days_overdue');

        // История заявок по этому же абоненту (кроме текущей). Раньше искали строго
        // по address_id — но компания образована слиянием ~10 провайдеров, у каждого
        // была своя учётная система, и один и тот же дом мог попасть в addresses
        // несколькими записями с разными address_id (одна "ул. Чапаева", другая
        // просто "Чапаева" — тот же дом, другой формат, см. память проекта). Из-за
        // этого настоящая история терялась. Теперь ищем среди ВСЕХ address_id этого
        // же дома (город + дом строго, улица — с нормализацией префикса ул./пр./пер.
        // и т.п., см. Address::normalizeStreet) — а совпадение либо по точной квартире,
        // либо по телефону, как и раньше (это и не даёт смешать разных абонентов
        // одного дома). Город НЕ нормализуем и не отбрасываем — одинаковые названия
        // улиц в разных городах (тоже нередкость) обязаны оставаться разными адресами.
        $addressHistory = [];
        if ($ticket->address_id && $ticket->address) {
            $streetNorm = \App\Models\Address::normalizeStreet($ticket->address->street);
            $sameBuildingAddressIds = \App\Models\Address::where('city', $ticket->address->city)
                ->where('building', $ticket->address->building)
                ->get(['id', 'street'])
                ->filter(fn($a) => \App\Models\Address::normalizeStreet($a->street) === $streetNorm)
                ->pluck('id');

            $addressHistory = Ticket::with(['type', 'status', 'act'])
                ->whereIn('address_id', $sameBuildingAddressIds)
                ->where('id', '!=', $ticket->id)
                ->where(function ($q) use ($ticket) {
                    $q->whereRaw('1 = 0');
                    if ($ticket->apartment) {
                        $q->orWhere('apartment', $ticket->apartment);
                    }
                    if ($ticket->phone) {
                        $q->orWhere('phone', $ticket->phone);
                    }
                })
                ->latest()
                ->take(20)
                ->get(['id', 'number', 'type_id', 'status_id', 'address_id',
                       'apartment', 'description', 'close_notes', 'created_at']);
        }

        // Последние звонки абонента -- сопоставляем по номеру телефона заявки.
        // Форматы телефона в calls (как пришло с АТС) и в заявке (как ввёл
        // оператор) не всегда совпадают дословно -- сравниваем по последним 7
        // цифрам, тем же способом, что и в CallLogController::index(). Статус
        // абонента -- это lanbilling_blocked СО ВРЕМЕНИ звонка (снимок, который
        // PbxController записал при поступлении звонка), не текущий статус из
        // биллинга -- показываем каким он был на тот момент, а не сейчас.
        $recentCalls = [];
        if ($ticket->phone) {
            $suffix = substr(preg_replace('/\D/', '', $ticket->phone), -7);
            if ($suffix) {
                $recentCalls = \App\Models\Call::where('phone', 'like', "%{$suffix}")
                    ->latest('called_at')
                    ->take(5)
                    ->get(['id', 'phone', 'called_at', 'lanbilling_blocked', 'operator_ext', 'queue_status', 'recording_path']);
            }
        }

        return Inertia::render('Tickets/Show', [
            'ticket'         => $ticket,
            'addressHistory' => $addressHistory,
            'recentCalls'    => $recentCalls,
            'canAccessRecordings' => request()->user()->canAccessCallRecordings() || app(\App\Services\LoginThrottleService::class)->isWhitelisted(request()->ip()),
            'blockedLabels'  => \App\Models\IvrLog::$blockedLabels,
            'materialsCatalog' => \App\Models\Material::active()->orderBy('sort_order')->orderBy('name')->get(['id','code','name','unit','price']),
            'promotions'     => \App\Models\Promotion::active()->get(['id', 'name', 'price']),
            'statuses'       => TicketStatus::active()->get(['id', 'name', 'color', 'slug', 'is_final']),
            'brigades'       => Brigade::with('members')->where(fn($q) => $q->where('is_active', true)->orWhere('id', $ticket->brigade_id))->orderBy('name')->get(),
            'canEdit'        => auth()->user()->can('update', $ticket),
            'canAssign'      => auth()->user()->can('assign', $ticket),
            'canClose'       => auth()->user()->can('close', $ticket),
            'canTransferToPon' => auth()->user()->can('transferToPon', $ticket),
            'ponSwitch'      => $ticket->ponSwitch?->only(['id', 'number']),
            'canCancel'      => auth()->user()->can('cancel', $ticket),
            'canComment'     => auth()->user()->can('comment', $ticket),
            'canDelete'      => auth()->user()->can('delete', $ticket),
            // Раньше "В работу"/"Пауза"/"Перенести" во фронте проверялись через
            // canClose — но у TicketPolicy это отдельные способности с другими
            // правилами (start/pause: только бригадир/монтажник/админ, без учёта
            // tickets.close; postpone: шире close — ещё head_support/operator).
            // Несовпадение приводило к тому, что кнопка показывалась не тем, кому
            // положено, и вела на 403 — см. память project-acts-feature, "403 на
            // недоступных действиях".
            'canStart'       => auth()->user()->can('start', $ticket),
            'canPause'       => auth()->user()->can('pause', $ticket),
            'canPostpone'    => auth()->user()->can('postpone', $ticket),
            'ticketTypes'    => TicketType::optionsFor($ticket->type_id)->get(['id', 'name', 'color']),
            'settings'       => [
                'lanbillingEnabled'    => (bool) \App\Models\SystemSetting::get('lanbilling_enabled', true),
                'work_hours_start'      => SystemSetting::get('work_hours_start', '09:00'),
                'work_hours_end'        => SystemSetting::get('work_hours_end', '17:00'),
                'schedule_step_minutes' => SystemSetting::get('schedule_step_minutes', 30),
                'work_days'             => SystemSetting::get('work_days', '1,2,3,4,5'),
            ],
        ]);
    }

    public function edit(Ticket $ticket): Response
    {
        $this->authorize('update', $ticket);

        $ticket->load(['address.territory', 'type', 'status', 'brigade', 'assignee']);

        return Inertia::render('Tickets/Edit', [
            'ticket'       => $ticket,
            'types'        => TicketType::optionsFor($ticket->type_id)->get(['id', 'name', 'color']),
            // Закрыть/отменить — только через отдельные действия с обязательной
            // причиной (кнопки в шапке карточки), не свободным дропдауном в
            // форме редактирования — см. UpdateTicketRequest, та же граница
            // продублирована в валидации на случай прямого запроса в обход UI.
            'statuses'     => TicketStatus::active()->where('is_final', false)->get(['id', 'name', 'color', 'slug']),
            'brigades'     => Brigade::with('members')->where(fn($q) => $q->where('is_active', true)->orWhere('id', $ticket->brigade_id))->orderBy('name')->get(),
            'serviceTypes' => ServiceType::active()->get(['id', 'name', 'color']),
            'settings' => [
                'lanbillingEnabled'    => (bool) \App\Models\SystemSetting::get('lanbilling_enabled', true),
                'work_hours_start'      => SystemSetting::get('work_hours_start', '09:00'),
                'work_hours_end'        => SystemSetting::get('work_hours_end', '17:00'),
                'schedule_step_minutes' => SystemSetting::get('schedule_step_minutes', 30),
                'work_days'             => SystemSetting::get('work_days', '1,2,3,4,5'),
            ],
        ]);
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validated();

        // Обновляем префикс номера если изменился участок
        $newServiceTypeId = $data['service_type_id'] ?? null;
        if ($newServiceTypeId != $ticket->service_type_id) {
            $serviceTypeName = $newServiceTypeId
                ? ServiceType::find($newServiceTypeId)?->name
                : null;
            // Просто переставить букву на тот же числовой хвост нельзя --
            // номер с этой буквой за эту дату мог уже быть занят другой
            // заявкой (упадёт tickets_number_unique). Генератор ищет
            // свободный номер сам. Дата в номере — дата СОЗДАНИЯ этой
            // заявки (ticket->created_at), не сегодняшняя: номер мог уже
            // быть показан/напечатан абоненту монтажником в поле, он не
            // должен "переехать" задним числом на день правки участка.
            Ticket::updateWithGeneratedNumber(
                $ticket,
                $data,
                fn() => Ticket::generateNumber($serviceTypeName, $ticket->created_at)
            );
            return redirect()->route('tickets.show', $ticket)->with('success', 'Заявка обновлена');
        }

        $ticket->update($data);
        return redirect()->route('tickets.show', $ticket)->with('success', 'Заявка обновлена');
    }

    public function destroy(Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('delete', $ticket);
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted(request()->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
        $ticket->delete();
        return redirect()->route('tickets.index')->with('success', 'Заявка удалена');
    }

    // === Действия по заявке ===

    public function start(Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('start', $ticket);
        $this->ticketService->updateStatus($ticket, 'in_progress', auth()->user());
        return back()->with('success', 'Заявка взята в работу');
    }

    public function pause(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('pause', $ticket);
        $this->ticketService->updateStatus($ticket, 'paused', auth()->user(), $request->comment);
        return back()->with('success', 'Заявка приостановлена');
    }

    public function transferToPon(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $connection = $this->ticketService->transferToPon($ticket, $request->user());

        return redirect()->route('connection-requests.index', ['open' => $connection->id])
            ->with('success', 'Ремонтная заявка переведена на переключение на PON.');
    }

    public function close(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('close', $ticket);
        $request->validate([
            'comment'      => 'nullable|string|max:2000',
            'act_type'     => 'nullable|in:regular,repair',
            'promotion_id' => [
                'nullable', 'integer', 'exists:promotions,id',
                function ($attribute, $value, $fail) use ($request, $ticket) {
                    if (!$value) return;
                    if (empty($request->input('materials'))) {
                        $fail('Акция применяется только вместе с материалами (нужен акт).');
                    }
                    if (!$ticket->type?->allows_promotion) {
                        $fail('Акция недоступна для этого типа заявки.');
                    }
                    if ($request->act_type !== 'regular') {
                        $fail('Акция доступна только для обычного типа акта.');
                    }
                },
            ],
        ]);

        $materialsData = $request->input('materials');
        if (is_string($materialsData)) {
            $materialsData = json_decode($materialsData, true) ?? [];
        }

        if (!empty($materialsData) && empty($request->act_type)) {
            return back()->withErrors(['act_type' => 'При использовании материалов обязателен тип акта.'])->withInput();
        }

        // Заявку могли переоткрыть и закрыть повторно — у неё уже есть акт
        // (acts.ticket_id уникален, второй Act::createWithGeneratedNumber() ниже
        // упадёт с ошибкой БД). Повторной отправкой материалов через форму
        // закрытия акт больше не пересоздаём — состав уже созданного акта
        // правится на его собственной странице (ActController::addMaterial и
        // т.д., см. ActPolicy::editMaterials — админ и бригадир).
        if (!empty($materialsData) && $ticket->act) {
            return back()->withErrors([
                'materials' => "У заявки уже есть акт №{$ticket->act->number}. Изменить список материалов можно на странице акта.",
            ])->withInput();
        }

        // attempts=3: см. Act::createWithGeneratedNumber() — конкурентное закрытие
        // с тем же префиксом номера акта может словить deadlock на lockForUpdate(),
        // Laravel в этом случае полностью переиграет транзакцию.
        \Illuminate\Support\Facades\DB::transaction(function () use ($ticket, $materialsData, $request) {
            $this->ticketService->updateStatus($ticket, 'closed', auth()->user(), $request->comment);

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $this->ticketService->storeAttachment($ticket, $file, auth()->user(), 'close');
                }
            }

            // Материалы теперь формируют Акт (Act + ActMaterial), а не пишутся на тикет напрямую —
            // см. фичу "Акты" (согласование Бригадир -> ПЭО/Логистика -> Абонотдел).
            if (!empty($materialsData) && is_array($materialsData)) {
                $promotion = $request->filled('promotion_id') ? \App\Models\Promotion::find($request->promotion_id) : null;

                $act = \App\Models\Act::createWithGeneratedNumber([
                    'ticket_id'       => $ticket->id,
                    'type'            => $request->act_type,
                    'status'          => 'pending_foreman',
                    'created_by'      => auth()->id(),
                    'promotion_id'    => $promotion?->id,
                    'promotion_name'  => $promotion?->name,
                    'promotion_price' => $promotion?->price,
                    // 2026-09-12: акт для обычной заявки больше не генерирует
                    // свой номер — берёт готовый номер заявки (см.
                    // Ticket::generateNumber()), тот виден монтажнику ещё до
                    // выезда, не только в момент закрытия.
                ], fn() => $ticket->number);

                foreach ($materialsData as $item) {
                    if (empty($item['material_id']) || empty($item['quantity'])) continue;
                    $material = \App\Models\Material::find($item['material_id']);
                    if ($material) {
                        $act->materials()->create([
                            'material_id'   => $material->id,
                            'material_name' => $material->name,
                            'material_code' => $material->code,
                            'material_unit' => $material->unit,
                            'price_at_time' => $material->price,
                            'quantity'      => $item['quantity'],
                            'created_by'    => auth()->id(),
                        ]);
                    }
                }

                $act->history()->create([
                    'user_id' => auth()->id(),
                    'action'  => 'created',
                ]);
            }
        }, 3);

        return back()->with('success', 'Заявка закрыта');
    }

    /**
     * Отмена заявки — отдельное действие от правки/статуса (см. память проекта):
     * раньше отменяли через форму редактирования, сменой статуса в свободном
     * дропдауне, без единого обязательного поля под причину. Причина здесь
     * обязательна и попадает и в close_notes (используется существующей
     * Telegram-рассылкой об отмене сегодняшних заявок, TicketObserver),
     * и отдельной строкой в журнал истории — общий "Статус: X → Отменена"
     * от TicketObserver тоже останется, это ожидаемо, дублирования смысла нет.
     */
    public function cancel(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('cancel', $ticket);
        $request->validate([
            'comment' => 'required|string|max:2000',
        ]);

        $this->ticketService->updateStatus($ticket, 'cancelled', auth()->user(), $request->comment);

        $ticket->history()->create([
            'user_id'   => auth()->id(),
            'action'    => 'cancelled',
            'new_value' => $request->comment,
        ]);

        return back()->with('success', 'Заявка отменена');
    }

    // Список уже занятых тайм-слотов бригады на дату — для UI-пикера времени
    // (например, при назначении даты подключения в разделе Подключений),
    // который должен показывать/дизейблить занятые слоты, а не только
    // подсказывать один первый свободный, как freeSlot() ниже. Те же условия
    // занятости, что и в TicketService::checkSlotConflict()/freeSlot() —
    // не final-статус + тот же brigade_id (+ service_type_id, если передан).
    public function occupiedSlots(Request $request): \Illuminate\Http\JsonResponse
    {
        $brigadeId     = $request->integer('brigade_id') ?: null;
        $serviceTypeId = $request->integer('service_type_id') ?: null;
        $date          = $request->filled('date')
            ? \Carbon\Carbon::parse($request->date)->toDateString()
            : today()->toDateString();

        $occupied = Ticket::whereDate('scheduled_at', $date)
            ->when($brigadeId, fn($q) => $q->where('brigade_id', $brigadeId))
            ->whereNotNull('scheduled_at')
            ->whereHas('status', fn($q) => $q->where('is_final', false))
            ->when($serviceTypeId, fn($q) => $q->where('service_type_id', $serviceTypeId))
            ->pluck('scheduled_at')
            ->map(fn($dt) => \Carbon\Carbon::parse($dt)->format('H:i'))
            ->unique()
            ->values();

        return response()->json(['occupied' => $occupied]);
    }

    public function freeSlot(Request $request): \Illuminate\Http\JsonResponse
    {
        $workStart     = SystemSetting::get('work_hours_start', '09:00');
        $workEnd       = SystemSetting::get('work_hours_end',   '17:00');
        $step          = (int) SystemSetting::get('schedule_step_minutes', 30);
        $brigadeId     = $request->integer('brigade_id') ?: null;
        $serviceTypeId = $request->integer('service_type_id') ?: null;
        // Строгий режим -- дату выбрал сам пользователь осознанно (например, монтажник
        // заводит заявку сегодняшним числом вечером, по уже выполненной на месте
        // работе) -- не откатываем на завтра только из-за того, что рабочий день
        // формально уже закончился, и не ищем свободный слот на другие дни вообще.
        // См. память проекта, feedback про "заявка на сегодня не выбирается".
        $strict = $request->boolean('strict_date');

        [$sh, $sm] = array_map('intval', explode(':', $workStart));
        [$eh, $em] = array_map('intval', explode(':', $workEnd));
        $startMins = $sh * 60 + $sm;
        $endMins   = $eh * 60 + $em;
        // Поиск стартует с переданной даты (например, когда пользователь уже выбрал день
        // вручную и слот оказался занят) — по умолчанию, как и раньше, с сегодня.
        $day = $request->filled('date') ? \Carbon\Carbon::parse($request->date)->startOfDay() : today();
        $nowMins = now()->hour * 60 + now()->minute;

        $maxAttempts = $strict ? 1 : 60;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++, $day->addDay()) {
            // Для сегодняшнего дня начинаем с ближайшего будущего слота, для остальных — с начала дня.
            // Слот обязательно выравниваем по сетке шага от $startMins — иначе "ближайшее будущее
            // время" (текущие часы:минуты + шаг) не совпадёт ни с одним <option> в TimePicker
            // (тот строит список только от рабочего начала дня кратно шагу), и выбор в интерфейсе
            // будет выглядеть пустым, хотя значение технически подставлено.
            // В строгом режиме это ограничение не действует -- время в пределах рабочего
            // дня допустимо, даже если оно уже прошло по часам (заявка задним числом).
            if ($day->isToday() && !$strict) {
                $raw = max($startMins, $nowMins + $step);
                $fromMins = $startMins + (int) ceil(($raw - $startMins) / $step) * $step;
            } else {
                $fromMins = $startMins;
            }

            if ($fromMins > $endMins) continue;

            // Те же условия, что и в TicketService::checkSlotConflict — иначе "свободный"
            // слот может тут же оказаться занятым при реальной проверке на сохранении.
            $occupied = Ticket::whereDate('scheduled_at', $day->toDateString())
                ->when($brigadeId, fn($q) => $q->where('brigade_id', $brigadeId))
                ->whereNotNull('scheduled_at')
                ->whereHas('status', fn($q) => $q->where('is_final', false))
                ->when($serviceTypeId, fn($q) => $q->where('service_type_id', $serviceTypeId))
                ->pluck('scheduled_at')
                ->mapWithKeys(fn($dt) => [\Carbon\Carbon::parse($dt)->format('H:i') => true]);

            for ($m = $fromMins; $m <= $endMins; $m += $step) {
                $slot = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                if (!$occupied->has($slot)) {
                    return response()->json(['datetime' => $day->format('Y-m-d') . 'T' . $slot]);
                }
            }
        }

        // Строгий режим: ничего не подошло на конкретно этот день -- не откатываем
        // дату, просто не подсказываем время, пользователь выберет сам.
        if ($strict) {
            return response()->json(['datetime' => null]);
        }

        return response()->json(['datetime' => today()->addDay()->format('Y-m-d') . 'T' . $workStart]);
    }

    public function postpone(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('postpone', $ticket);
        $request->validate([
            'scheduled_at' => 'required|date',
            'comment'      => 'nullable|string|max:2000',
        ]);

        $ticket->update(['scheduled_at' => $request->scheduled_at]);
        $this->ticketService->updateStatus($ticket, 'postponed', auth()->user(), $request->comment);

        return back()->with('success', 'Заявка перенесена на ' . \Carbon\Carbon::parse($request->scheduled_at)->format('d.m.Y H:i'));
    }

    public function bulkClose(Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
        $request->validate([
            'ids'        => 'required|array|min:1|max:500',
            'ids.*'      => 'integer|exists:tickets,id',
            'comment'    => 'nullable|string|max:2000',
            'act_number' => 'nullable|string|max:50',
        ]);

        $actNumber = filled($request->act_number) ? $request->act_number : 'б/а';
        $tickets   = Ticket::findMany($request->ids);
        $user      = auth()->user();

        foreach ($tickets as $ticket) {
            if ($user->cannot('close', $ticket)) continue;
            \Illuminate\Support\Facades\DB::transaction(function () use ($ticket, $actNumber, $request, $user) {
                $ticket->update(['act_number' => $actNumber]);
                $this->ticketService->updateStatus($ticket, 'closed', $user, $request->comment);
            });
        }

        return response()->json(['ok' => true, 'count' => $tickets->count()]);
    }

    public function bulkReschedule(Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
        $request->validate([
            'ids'          => 'required|array|min:1|max:500',
            'ids.*'        => 'integer|exists:tickets,id',
            'scheduled_at' => 'required|date',
            'comment'      => 'nullable|string|max:2000',
        ]);

        $tickets = Ticket::findMany($request->ids);
        $user    = auth()->user();

        foreach ($tickets as $ticket) {
            if ($user->cannot('postpone', $ticket)) continue;
            $ticket->update(['scheduled_at' => $request->scheduled_at]);
            $this->ticketService->updateStatus($ticket, 'postponed', $user, $request->comment);
        }

        return response()->json(['ok' => true, 'count' => $tickets->count()]);
    }

    public function reopen(Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('update', $ticket);
        $this->ticketService->updateStatus($ticket, 'new', auth()->user());
        return back()->with('success', 'Заявка переоткрыта');
    }

    public function assign(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('assign', $ticket);
        $request->validate([
            'brigade_id' => 'nullable|exists:brigades,id',
            'user_id'    => 'nullable|exists:users,id',
        ]);
        $this->ticketService->assign($ticket, $request->brigade_id, $request->user_id, auth()->user());
        return back()->with('success', 'Бригада назначена');
    }

    // Отдельное узкое действие -- смена типа заявки, доступна и для уже
    // закрытой заявки (полная форма редактирования для закрытых скрыта в
    // UI и не проходит по валидации status_id), чтобы бригадир мог
    // поменять тип уже закрытой заявки под акцию на акте, не переоткрывая
    // её целиком (переоткрытие тянет за собой статус/уведомления).
    public function updateType(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('update', $ticket);
        $data = $request->validate([
            'type_id' => ['bail', 'required', 'integer', 'exists:ticket_types,id', TicketType::selectionRule($ticket->type_id)],
        ]);
        $ticket->update($data);
        return back()->with('success', 'Тип заявки изменён');
    }


    public function map(): Response
    {
        $this->authorize('viewAny', Ticket::class);
        return Inertia::render('Tickets/Map');
    }

    public function mapData(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('viewAny', Ticket::class);
        $period = $request->get('period', 'week');
        $from = match($period) {
            'today' => now()->startOfDay(),
            'week'  => now()->subWeek()->startOfDay(),
            'month' => now()->subMonth()->startOfDay(),
            default => now()->subWeek()->startOfDay(),
        };

        $points = Ticket::query()
            ->join('addresses', 'tickets.address_id', '=', 'addresses.id')
            ->join('ticket_statuses', 'tickets.status_id', '=', 'ticket_statuses.id')
            ->join('ticket_types', 'tickets.type_id', '=', 'ticket_types.id')
            ->whereNotNull('addresses.lat')
            ->whereNotNull('addresses.lng')
            ->where('tickets.created_at', '>=', $from)
            ->select([
                'tickets.id',
                'tickets.number',
                'tickets.created_at',
                'ticket_statuses.name as status_name',
                'ticket_types.name as type_name',
                'addresses.lat',
                'addresses.lng',
                'addresses.city',
                'addresses.street',
                'addresses.building',
                'addresses.apartment',
            ])
            ->orderBy('tickets.created_at', 'desc')
            ->get()
            ->map(fn($t) => [
                'id'     => $t->id,
                'num'    => $t->number,
                'lat'    => (float) $t->lat,
                'lng'    => (float) $t->lng,
                'addr'   => implode(', ', array_filter([$t->city, $t->street, $t->building, $t->apartment ? 'кв.'.$t->apartment : null])),
                'status' => $t->status_name,
                'type'   => $t->type_name,
                'date'   => \Carbon\Carbon::parse($t->created_at)->format('d.m.Y'),
            ]);

        return response()->json($points);
    }

    public function addComment(AddCommentRequest $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('comment', $ticket);

        $comment = $ticket->comments()->create([
            'user_id'     => auth()->id(),
            'body'        => $request->body,
            'is_internal' => $request->boolean('is_internal'),
        ]);

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $this->ticketService->storeAttachment($ticket, $file, auth()->user(), 'comment', $comment->id);
            }
        }

        return back()->with('success', 'Комментарий добавлен');
    }
}
