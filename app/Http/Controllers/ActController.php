<?php

namespace App\Http\Controllers;

use App\Models\ConnectionRequest;
use App\Models\{Act, ActMaterial, Brigade, Material};
use App\Services\ActService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ActController extends Controller
{
    public function __construct(private ActService $actService) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', Act::class);
        $user = auth()->user();
        $tab  = in_array($request->tab, ['active', 'archive', 'reports', 'all', 'surveys', 'survey_settings']) ? $request->tab : 'active';
        // Опросы абонентов (2026-09-24): вкладки видны только с правами surveys.conduct / surveys.manage
        // Старые ссылки на вкладку "Отчёты" Актов ведут в общий раздел Отчёты (2026-09-24)
        if ($tab === 'reports') {
            return redirect()->route('reports.index', ['tab' => 'materials']);
        }
        $canViewReports = $user->isAdmin() || $user->isHeadSupport() || $user->hasPermission('reports.view');
        $surveyAccess = ['conduct' => $user->hasPermission('surveys.conduct'), 'manage' => $user->hasPermission('surveys.manage')];
        if (($tab === 'surveys' && !$surveyAccess['conduct']) || ($tab === 'survey_settings' && !$surveyAccess['manage'])) {
            $tab = 'active';
        }

        // Отчёты — сама вкладка видна всем, кто видит Акты, но содержимое (пока
        // это перенесённый сюда "Расход материалов" из общих Отчётов) доступно
        // только тем, у кого reports.view/admin/head_support — ПЭО/Логистика/
        // Абонотдел получили reports.view ещё в миграции ролей 2026-07-15,
        // бригадир/монтажник — нет (см. память project-acts-feature).
        if (in_array($tab, ['surveys', 'survey_settings'])) {
            return Inertia::render('Acts/Index', [
                'tab'             => $tab,
                'acts'            => null,
                'filters'         => [],
                'surveyAccess'    => $surveyAccess,
                'authUserId'      => $user->id,
                'canViewReports'  => $canViewReports,
                'canBulkArchive'  => $user->isSuperAdmin(),
            ]);
        }

        // Единая формула видимости по территориям (2026-08-04) — та же, что и
        // в Заявках: User::territoryScopeIds() (территории бригад ∪ личные
        // территории) для всех, кроме admin (хардкод-байпас). Раньше здесь
        // был отдельный, более узкий скоуп специально для Актов — строго по
        // ticket.brigade_id (сужение от 2026-07-15) — теперь скоуп Актов
        // приведён к тому же принципу, что и остальные сущности: бригадир/
        // монтажник видит акт, если территория заявки/заявки на подключение
        // входит в его территории, а не только если акт от заявки буквально
        // назначенной его бригаде. ПЭО/Логистика теперь формально проходят
        // через ту же формулу, но у них все территории в данных (бэкфилл
        // 2026-08-04) — на практике как и раньше видят все акты.
        $scopeToTerritory = !$user->isAdmin();
        $userTerritories  = $scopeToTerritory ? $user->territoryScopeIds() : collect();

        // Джойны нужны для сортировки/группировки по территории и бригаде —
        // задел под будущие отчёты по актам (см. память project-acts-feature).
        // Акт теперь бывает от заявки (tickets) ИЛИ от заявки на подключение
        // (connection_requests) — территория/бригада берутся COALESCE'ом
        // источника, который реально заполнен для этого акта.
        $query = Act::query()
            ->select('acts.*')
            ->leftJoin('tickets', 'tickets.id', '=', 'acts.ticket_id')
            ->leftJoin('addresses', 'addresses.id', '=', 'tickets.address_id')
            ->leftJoin('connection_requests', 'connection_requests.id', '=', 'acts.connection_request_id')
            ->leftJoin('territories', function ($join) {
                $join->on('territories.id', '=', DB::raw('COALESCE(addresses.territory_id, connection_requests.territory_id)'));
            })
            ->leftJoin('brigades', function ($join) {
                $join->on('brigades.id', '=', DB::raw('COALESCE(tickets.brigade_id, connection_requests.brigade_id)'));
            })
            ->with([
                'ticket:id,number,address_id,apartment,brigade_id,type_id,service_type_id',
                'ticket.address:id,city,street,building,apartment,territory_id',
                'ticket.address.territory:id,name',
                'ticket.brigade:id,name',
                'connectionRequest:id,name,phone,address_string,territory_id,brigade_id',
                'connectionRequest.territory:id,name',
                'connectionRequest.brigade:id,name',
                'materials',
                'creator:id,name',
                'foremanReviewer:id,name',
                'peoProcessor:id,name',
                'logisticsProcessor:id,name',
                'subscriberDeptProcessor:id,name',
                'subscriberDeptCompleter:id,name',
                'canceller:id,name',
            ])
            ->when($scopeToTerritory, fn($q) =>
                $q->whereIn(DB::raw('COALESCE(addresses.territory_id, connection_requests.territory_id)'), $userTerritories)
            )
            ->when($request->type, fn($q) => $q->where('acts.type', $request->type))
            ->when($request->brigade, fn($q) => $request->brigade === 'none'
                ? $q->whereNull(DB::raw('COALESCE(tickets.brigade_id, connection_requests.brigade_id)'))
                : $q->where(DB::raw('COALESCE(tickets.brigade_id, connection_requests.brigade_id)'), $request->brigade)
            )
            // Ссылки из отчёта "Выполнено работ" (2026-09-24): тип обычной заявки /
            // вид заявки на подключение и период закрытия. Период -- по closed_at
            // заявки или последнему закрытию подключения.
            // ticket_type может быть списком через запятую -- см. TicketController::index.
            ->when($request->ticket_type, fn($q) => $q->whereIn('tickets.type_id', explode(',', (string) $request->ticket_type)))
            ->when($request->kind, fn($q) => $q->where('connection_requests.kind', $request->kind))
            ->when($request->closed_from || $request->closed_to, function ($q) use ($request) {
                $from = $request->closed_from ? $request->closed_from . ' 00:00:00' : '1970-01-01 00:00:00';
                $to   = $request->closed_to   ? $request->closed_to   . ' 23:59:59' : '2999-12-31 23:59:59';
                $q->where(function ($qq) use ($from, $to) {
                    $qq->whereBetween('tickets.closed_at', [$from, $to])
                       ->orWhere(fn($x) => $x->where('connection_requests.status', 'closed')
                                               ->whereNull('connection_requests.deleted_at')
                                               ->whereBetween(DB::raw(ConnectionRequest::COMPLETED_AT_SQL), [$from, $to]));
                });
            })
            // Поиск (2026-09-14) — раньше работал только в Архиве, теперь одинаково
            // на обеих вкладках: находит акт независимо от того, завершён он или
            // ещё в работе, не нужно заранее гадать/переключать вкладку.
            //
            // По словам, а не фразой целиком (2026-09-14) — тот же приём, что в
            // Address::scopeSearch() для раздела Адресов: строка бьётся на слова,
            // каждое слово должно найтись ГДЕ-ТО (в любом из полей, не обязательно
            // в одном), слова между собой — через AND. Без этого "Гвардейский 5 39"
            // не находило ничего: ни одно поле не содержит всю фразу целиком (улица,
            // дом и квартира — разные колонки). tickets/addresses уже присоединены
            // выше (leftJoin) — можно обращаться к их колонкам напрямую, без under
            // whereHas-подзапросов на каждое слово.
            ->when($request->date, fn($q) => $q->whereDate('acts.created_at', $request->date))
            ->when($request->search, function ($q) use ($request) {
                $words = array_values(array_filter(preg_split('/\s+/u', trim($request->search))));
                foreach ($words as $word) {
                    $like = '%' . $word . '%';
                    $q->where(function ($qq) use ($like) {
                        $qq->where('acts.number', 'like', $like)
                           ->orWhere('tickets.number', 'like', $like)
                           ->orWhere('tickets.apartment', 'like', $like)
                           ->orWhere('addresses.city', 'like', $like)
                           ->orWhere('addresses.street', 'like', $like)
                           ->orWhere('addresses.building', 'like', $like)
                           ->orWhere('addresses.apartment', 'like', $like)
                           ->orWhere('connection_requests.address_string', 'like', $like)
                           ->orWhere('connection_requests.name', 'like', $like)
                           ->orWhere('connection_requests.phone', 'like', $like);
                    });
                }
            });

        if ($tab === 'archive') {
            // Полностью завершённые + отменённые акты уходят сюда с главной
            // вкладки -- для обоих статусов больше ничего не требуется делать,
            // разница видна по бейджу статуса в строке (см. Acts/Index.vue).
            $query->whereIn('acts.status', ['completed', 'cancelled']);

            $sortable = [
                // COALESCE -- у отменённого акта нет subscriber_dept_completed_at,
                // сортируем по факту его собственной "финальной" даты.
                'completed_at' => 'COALESCE(acts.subscriber_dept_completed_at, acts.cancelled_at)',
                'created_at'   => 'acts.created_at',
                'number'       => 'acts.number',
            ];
            $sortColumn = $sortable[$request->sort] ?? $sortable['completed_at'];
            $sortDir    = $request->sort_dir === 'asc' ? 'asc' : 'desc';
            $query->orderByRaw("{$sortColumn} {$sortDir}");
        } elseif ($tab === 'all') {
            // Все акты независимо от статуса -- открывается только по ссылкам из отчёта
            $query->orderByDesc('acts.created_at');
        } else {
            $query->whereNotIn('acts.status', ['completed', 'cancelled'])
                ->when($request->status, fn($q) => $q->where('acts.status', $request->status))
                ->orderBy('territories.sort_order')
                ->orderBy('territories.name')
                ->orderBy('brigades.name')
                ->orderByDesc('acts.created_at');
        }

        $acts = $query->paginate(30)->withQueryString();

        return Inertia::render('Acts/Index', [
            'tab'        => $tab,
            'acts'       => $acts,
            'filters'    => $request->only(['status', 'type', 'brigade', 'search', 'sort', 'sort_dir', 'date', 'ticket_type', 'kind', 'closed_from', 'closed_to']),
            'reportFilterLabel' => $this->reportFilterLabel($request),
            'surveyAccess' => $surveyAccess,
            'canViewReports' => $canViewReports,
            'canBulkArchive' => $user->isSuperAdmin(),
            'authUserId' => $user->id,
            'brigades'   => Brigade::orderBy('name')->get(['id', 'name']),
        ]);
    }

    // Подпись фильтра, пришедшего из отчёта "Выполнено работ" (плашка над списком)
    private function reportFilterLabel(Request $request): ?string
    {
        if (!$request->ticket_type && !$request->kind && !$request->closed_from && !$request->closed_to) {
            return null;
        }
        $parts = [];
        if ($request->ticket_type) {
            $ids = explode(',', (string) $request->ticket_type);
            $parts[] = DB::table('ticket_types')->whereIn('id', $ids)->orderByRaw('FIELD(id, ' . implode(',', $ids) . ')')->pluck('name')->implode(' + ');
        }
        if ($request->kind) {
            $parts[] = $request->kind === 'switch' ? 'Заявка: Перекл. на PON' : 'Заявка на подключение';
        }
        if ($request->brigade) {
            $parts[] = $request->brigade === 'none' ? 'Без бригады' : DB::table('brigades')->where('id', $request->brigade)->value('name');
        }
        if ($request->closed_from || $request->closed_to) {
            $f = $request->closed_from ? \Carbon\Carbon::parse($request->closed_from)->format('d.m.Y') : '';
            $t = $request->closed_to   ? \Carbon\Carbon::parse($request->closed_to)->format('d.m.Y')   : '';
            $parts[] = 'закрыто ' . ($f === $t || !$t ? $f : "$f — $t");
        }
        return implode(' · ', array_filter($parts));
    }

    public function show(Act $act): Response
    {
        $this->authorize('view', $act);

        $act->load([
            'ticket.address.territory', 'ticket.type', 'ticket.serviceType',
            'connectionRequest.territory', 'connectionRequest.brigade',
            'materials.material',
            'history.user',
            'creator', 'foremanReviewer', 'peoProcessor', 'logisticsProcessor',
            'subscriberDeptProcessor', 'subscriberDeptCompleter', 'canceller',
        ]);

        $user = auth()->user();

        return Inertia::render('Acts/Show', [
            'act' => $act,
            'can' => [
                'foremanReview'         => $user->can('foremanReview', $act),
                'processPeo'            => $user->can('processPeo', $act),
                'processLogistics'      => $user->can('processLogistics', $act),
                'processSubscriberDept' => $user->can('processSubscriberDept', $act),
                'complete'              => $user->can('complete', $act),
                'editMaterials'    => $user->can('editMaterials', $act),
                'editFree'         => $user->can('editFree', $act),
                'acknowledge'      => $user->can('acknowledge', $act),
                'cancel'           => $user->can('cancel', $act),
            ],
            'materialsCatalog' => Material::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'unit', 'price']),
            'promotions'      => \App\Models\Promotion::active()->get(['id', 'name', 'price']),
        ]);
    }

    /**
     * Печатная форма акта — доступна только после утверждения бригадиром
     * (не в pending_foreman), см. память project-acts-feature. Список
     * материалов — только реально использованные (act.materials), не общий
     * каталог: бумажный шаблон, на котором это основано, содержит фиксированный
     * список из 16 позиций с пустыми клетками под ручное заполнение — тут
     * вместо клеток печатаются только позиции, которые реально есть на акте.
     */
    public function print(Act $act): \Illuminate\Http\Response
    {
        $this->authorize('view', $act);
        abort_if($act->status === 'pending_foreman', 404, 'Печать доступна после утверждения бригадиром.');

        $act->load(['ticket.address', 'connectionRequest', 'materials', 'creator']);

        $customerName = $act->ticket
            ? $act->ticket->address?->subscriber_name
            : $act->connectionRequest?->name;

        $address = $act->ticket
            ? $act->ticket->full_address
            : $act->connectionRequest?->address_string;

        $materialsTotal = $act->materials->sum(fn($m) => $m->price_at_time * $m->quantity);
        // Акция (только у актов заявок на подключение) — абонент по факту платит
        // фиксированную акционную цену, а не сумму материалов; сама сумма
        // материалов остаётся в печатной форме отдельной строкой для сверки —
        // см. память project-acts-feature, "Акции по подключениям". Ручная
        // отметка "бесплатно для абонента" главнее акции — обнуляет К ОПЛАТЕ
        // целиком (2026-12-09).
        $amountDue = $act->free_for_subscriber ? 0.0 : ($act->promotion_price ?? $materialsTotal);

        // Только дата, без ФИО обработавшего — печатная форма это физический
        // документ под ручную подпись/штамп отдела, печатать туда имя из
        // системы вместо места под подпись странно выглядит (пользователь
        // 2026-07-16). Кто именно обработал — и так видно в самой карточке
        // акта в системе, дублировать на бумаге не нужно.
        $mark = fn(?string $at) => $at ? \Carbon\Carbon::parse($at)->format('d.m.Y') : '______________';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('acts.print', [
            'act'                => $act,
            'customerName'       => $customerName,
            'address'            => $address,
            'createdAt'          => $act->created_at->format('d.m.Y'),
            'installerName'      => $act->creator?->name,
            'materialsTotal'     => $materialsTotal,
            'amountDue'          => $amountDue,
            'promotionName'      => $act->promotion_name,
            'freeForSubscriber'  => $act->free_for_subscriber,
            'markForeman'        => $mark($act->foreman_reviewed_at),
            'markPeo'            => $act->type === 'regular' ? $mark($act->peo_processed_at) : 'не требуется',
            'markLogistics'      => $mark($act->logistics_processed_at),
            'markSubscriberDept' => $mark($act->subscriber_dept_processed_at),
            'materialsCorrectedAt' => $act->materials_corrected_at
                ? \Carbon\Carbon::parse($act->materials_corrected_at)->format('d.m.Y H:i')
                : null,
        ]);

        return $pdf->stream("act-{$act->number}.pdf");
    }

    public function approve(Act $act): RedirectResponse
    {
        $this->authorize('foremanReview', $act);
        $this->actService->approve($act, auth()->user());

        return back()->with('success', 'Акт утверждён');
    }

    /**
     * Отмена акта — абонент отказался оплачивать/отказался от услуг уже
     * после выполнения работ. Акт не удаляется (данные о работах/материалах
     * остаются), просто уходит в терминальный статус рядом с completed.
     * Причина обязательна — то же самое, что foreman_return_comment у
     * возврата бригадиром, только здесь это решение более высокого уровня.
     */
    public function cancel(Request $request, Act $act): RedirectResponse
    {
        $this->authorize('cancel', $act);
        $request->validate(['comment' => 'required|string|max:1000']);

        $user = auth()->user();
        $act->update([
            'status'         => 'cancelled',
            'cancelled_by'   => $user->id,
            'cancelled_at'   => now(),
            'cancel_comment' => $request->comment,
        ]);
        $this->logHistory($act, $user->id, 'cancelled', null, null, $request->comment);

        return back()->with('success', 'Акт отменён');
    }

    public function processPeo(Act $act): RedirectResponse
    {
        $this->authorize('processPeo', $act);
        $user = auth()->user();

        $act->peo_processed_by = $user->id;
        $act->peo_processed_at = now();
        $this->recomputeAfterProcessing($act);
        $act->save();

        $this->logHistory($act, $user->id, 'peo_processed');

        return back()->with('success', 'Отмечено как обработано ПЭО');
    }

    public function processLogistics(Act $act): RedirectResponse
    {
        $this->authorize('processLogistics', $act);
        $user = auth()->user();

        $act->logistics_processed_by = $user->id;
        $act->logistics_processed_at = now();
        $this->recomputeAfterProcessing($act);
        $act->save();

        $this->logHistory($act, $user->id, 'logistics_processed');

        return back()->with('success', 'Отмечено как обработано Логистикой');
    }

    public function processSubscriberDept(Act $act): RedirectResponse
    {
        $this->authorize('processSubscriberDept', $act);
        $user = auth()->user();

        $act->subscriber_dept_processed_by = $user->id;
        $act->subscriber_dept_processed_at = now();
        $this->recomputeAfterProcessing($act);
        $act->save();

        $this->logHistory($act, $user->id, 'subscriber_dept_processed');

        return back()->with('success', 'Отмечено как обработано Абонотделом');
    }

    public function complete(Act $act): RedirectResponse
    {
        $this->authorize('complete', $act);
        $user = auth()->user();

        $act->update([
            'status'                       => 'completed',
            'subscriber_dept_completed_by' => $user->id,
            'subscriber_dept_completed_at' => now(),
        ]);
        $this->logHistory($act, $user->id, 'completed');

        return back()->with('success', 'Акт завершён и отправлен в архив');
    }

    /** Бригадир добавляет новую позицию материала — только в pending_foreman (см. ActPolicy::editMaterials) */
    public function addMaterial(Request $request, Act $act): RedirectResponse
    {
        $this->authorize('editMaterials', $act);
        $request->validate([
            'material_id' => 'required|exists:materials,id',
            'quantity'    => 'required|numeric|min:0.001',
        ]);

        $this->actService->addMaterial($act, auth()->user(), (int) $request->material_id, (float) $request->quantity);

        return back()->with('success', 'Материал добавлен в акт');
    }

    /** Бригадир меняет количество существующей позиции */
    public function updateMaterial(Request $request, Act $act, ActMaterial $material): RedirectResponse
    {
        $this->authorize('editMaterials', $act);
        abort_unless($material->act_id === $act->id, 404);
        $request->validate(['quantity' => 'required|numeric|min:0.001']);

        $this->actService->updateMaterial($act, $material, auth()->user(), (float) $request->quantity);

        return back()->with('success', 'Материал изменён');
    }

    /** Бригадир удаляет позицию — сама запись стирается, но остаётся в истории (для подсветки монтажнику) */
    public function removeMaterial(Act $act, ActMaterial $material): RedirectResponse
    {
        $this->authorize('editMaterials', $act);
        abort_unless($material->act_id === $act->id, 404);

        $this->actService->removeMaterial($act, $material, auth()->user());

        return back()->with('success', 'Материал удалён из акта');
    }

    /**
     * Назначить/снять акцию на уже созданном акте -- та же авторизация и то
     * же окно, что и у правки материалов (editMaterials): доступность акции
     * проверяется заново по текущему типу заявки/подключения, а не по
     * значению, зафиксированному при закрытии заявки (см. память
     * project-acts-type-promotion-editing-gap, живой кейс i-022108).
     */
    public function updatePromotion(Request $request, Act $act): RedirectResponse
    {
        $this->authorize('editMaterials', $act);
        $request->validate([
            'promotion_id' => 'nullable|integer|exists:promotions,id',
        ]);

        $promotionId = $request->input('promotion_id');

        if ($promotionId !== null) {
            $eligible = $act->connection_request_id !== null
                || ($act->ticket_id !== null && (bool) $act->ticket?->type?->allows_promotion);

            if (!$eligible) {
                return back()->withErrors(['promotion_id' => 'Акция недоступна для этого типа заявки.']);
            }
        }

        $this->actService->updatePromotion($act, auth()->user(), $promotionId !== null ? (int) $promotionId : null);

        return back()->with('success', $promotionId !== null ? 'Акция применена к акту' : 'Акция снята с акта');
    }

    /**
     * Ручная отметка "бесплатно для абонента" — независимо от акций, та же
     * авторизация, что и у правки материалов/акции (editMaterials).
     */
    public function updateFree(Request $request, Act $act): RedirectResponse
    {
        $this->authorize('editFree', $act);
        $request->validate(['free_for_subscriber' => 'required|boolean']);

        $this->actService->setFreeForSubscriber($act, auth()->user(), (bool) $request->boolean('free_for_subscriber'));

        return back()->with('success', $request->boolean('free_for_subscriber') ? 'Акт отмечен бесплатным для абонента' : 'Отметка "бесплатно" снята');
    }

    /** Монтажник подтверждает, что увидел правки бригадира в составе акта */
    public function acknowledge(Act $act): RedirectResponse
    {
        $this->authorize('acknowledge', $act);
        $this->actService->acknowledge($act, auth()->user());

        return back()->with('success', 'Изменения подтверждены');
    }

    /**
     * Требуемые для гейта "отправить в архив" стороны зависят от типа акта:
     * regular — ПЭО + Логистика + виза Абонотдела, repair — Логистика + виза
     * Абонотдела (ПЭО не участвует, см. память project-acts-feature). Каждая
     * из сторон отмечается независимо, в любом порядке — статус
     * становится pending_subscriber_dept, как только обработаны ВСЕ
     * требуемые стороны (включая саму визу Абонотдела), и только тогда у
     * Абонотдела появляется кнопка "Отправить в архив" (complete).
     *
     * Сторона дополнительно исключается из требуемых, если у её роли сейчас
     * НЕТ права на обработку актов (Настройки → Роли → acts.process_*) —
     * иначе акт застревал бы навсегда в processing, ожидая отметку, которую
     * структурно некому поставить. Живой кейс (2026-10-16): роль "Логистика"
     * лишилась acts.process_logistics, и 409 актов за сентябрь зависли в
     * processing. См. Role::hasPermission().
     */
    private function recomputeAfterProcessing(Act $act): void
    {
        // Отменённый акт (2026-10-31) обрабатывается ПЭО/Логистикой/Абонотделом
        // уже постфактум (см. ActPolicy::processLogistics) -- статус должен
        // остаться cancelled, а не улететь обратно в processing/pending_subscriber_dept,
        // иначе акт "воскресает" из архива в активную очередь.
        if ($act->status === 'cancelled') return;

        $candidates = $act->type === 'regular'
            ? ['peo', 'logistics', 'subscriber_dept']
            : ['logistics', 'subscriber_dept'];

        $required = array_values(array_filter($candidates, fn(string $side) => $this->sideRequired($side)));

        $fields = [
            'peo'             => 'peo_processed_at',
            'logistics'       => 'logistics_processed_at',
            'subscriber_dept' => 'subscriber_dept_processed_at',
        ];

        $done = collect($required)->every(fn(string $side) => $act->{$fields[$side]} !== null);

        $act->status = $done ? 'pending_subscriber_dept' : 'processing';
    }

    /** Нужна ли виза этой стороны вообще — есть ли у её роли право её ставить */
    private function sideRequired(string $side): bool
    {
        static $cache = [];
        if (!array_key_exists($side, $cache)) {
            $role = \App\Models\Role::where('slug', $side)->first();
            $cache[$side] = $role ? $role->hasPermission("acts.process_{$side}") : true;
        }
        return $cache[$side];
    }

    private function logHistory(
        Act $act, int $userId, string $action,
        ?string $field = null, ?string $old = null, ?string $new = null,
        ?int $relatedMaterialId = null
    ): void {
        $act->history()->create([
            'user_id'             => $userId,
            'action'              => $action,
            'field'               => $field,
            'old_value'           => $old,
            'new_value'           => $new,
            'related_material_id' => $relatedMaterialId,
        ]);
    }

    /**
     * Массовая отправка в архив за период — только для User::isSuperAdmin()
     * (2026-10-16, прямая просьба пользователя после ручной разовой чистки
     * сентябрьского бэклога). Делает ровно то же, что тогда делалось скриптом
     * вручную: сперва пересчитывает статус у 'processing' актов периода (вдруг
     * сторона перестала требоваться из-за выключенного acts.process_* у роли,
     * см. recomputeAfterProcessing/sideRequired), затем отправляет в архив все
     * акты периода, оказавшиеся в pending_subscriber_dept. Акты, которым
     * реально не хватает чьей-то визы (право включено, но никто не отметил),
     * не трогает.
     */
    public function bulkArchivePreview(Request $request)
    {
        abort_unless(auth()->user()->isSuperAdmin(), 403);
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        [$ready, $blocked] = $this->bulkArchiveScope($data['from'], $data['to']);

        return response()->json([
            'ready'   => $ready->count(),
            'blocked' => [
                'peo'             => $blocked->filter(fn($a) => $a->peo_processed_at === null && $a->type === 'regular')->count(),
                'logistics'       => $blocked->filter(fn($a) => $a->logistics_processed_at === null)->count(),
                'subscriber_dept' => $blocked->filter(fn($a) => $a->subscriber_dept_processed_at === null)->count(),
            ],
        ]);
    }

    public function bulkArchive(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->isSuperAdmin(), 403);
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $user = auth()->user();

        $archived = 0;
        DB::transaction(function () use ($data, $user, &$archived) {
            [$ready] = $this->bulkArchiveScope($data['from'], $data['to']);
            foreach ($ready as $act) {
                $act->update([
                    'status'                       => 'completed',
                    'subscriber_dept_completed_by' => $user->id,
                    'subscriber_dept_completed_at' => now(),
                ]);
                $this->logHistory($act, $user->id, 'completed');
                $archived++;
            }
        });

        return back()->with('success', "Отправлено в архив: {$archived}");
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<Act>, 1: \Illuminate\Support\Collection<Act>}
     *   [готовые к архиву (с учётом пересчёта по текущим правам ролей),
     *    всё ещё заблокированные акты периода — для статистики "чего не хватает"]
     */
    private function bulkArchiveScope(string $from, string $to): array
    {
        $range = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $fields = [
            'peo'             => 'peo_processed_at',
            'logistics'       => 'logistics_processed_at',
            'subscriber_dept' => 'subscriber_dept_processed_at',
        ];

        $processing = Act::whereBetween('created_at', $range)->where('status', 'processing')->get();

        $ready   = collect();
        $blocked = collect();
        foreach ($processing as $act) {
            $candidates = $act->type === 'regular' ? ['peo', 'logistics', 'subscriber_dept'] : ['logistics', 'subscriber_dept'];
            $required = array_filter($candidates, fn($s) => $this->sideRequired($s));
            $done = collect($required)->every(fn($s) => $act->{$fields[$s]} !== null);
            $done ? $ready->push($act) : $blocked->push($act);
        }

        $alreadyPending = Act::whereBetween('created_at', $range)->where('status', 'pending_subscriber_dept')->get();

        return [$ready->merge($alreadyPending), $blocked];
    }
}
