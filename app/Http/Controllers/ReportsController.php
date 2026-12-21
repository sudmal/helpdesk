<?php

namespace App\Http\Controllers;

use App\Models\ConnectionRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    /**
     * Раздел Отчёты: общие вкладки — только view-general-reports (админ/начальник ТП),
     * вкладка "Работы/Материалы" (бывшие отчёты во вкладке Акты) — ещё и reports.view
     * (ПЭО/Логистика/Абонотдел). Deep-link: ?tab=materials&sub=works|consumption|revenue|monthly.
     */
    public function index(Request $request)
    {
        $user      = $request->user();
        $canViewGeneralReports = $user->can('view-general-reports');
        abort_unless($canViewGeneralReports || $user->hasPermission('reports.view'), 403);

        return Inertia::render('Reports/Index', [
            'territories'       => DB::table('territories')->orderBy('name')->get(['id', 'name']),
            'canManageSettings' => $canViewGeneralReports,
            'initialTab'        => (string) $request->query('tab', ''),
            'initialSub'        => (string) $request->query('sub', 'works'),
        ]);
    }

    private function parseRange(Request $request): array
    {
        $from = $request->get('from', now()->toDateString());
        $to   = $request->get('to',   now()->toDateString());

        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    public function brigadeEfficiencyData(Request $request)
    {
        [$from, $to] = $this->parseRange($request);
        return response()->json($this->brigadeEfficiency($from, $to));
    }

    public function territoryFrequencyData(Request $request)
    {
        [$from, $to] = $this->parseRange($request);
        return response()->json($this->territoryFrequency($from, $to));
    }

    /**
     * Перенесено во вкладку "Отчёты" раздела Акты (2026-07-15) — доступ шире,
     * чем у общих Отчётов (view-general-reports): ПЭО/Логистика/Абонотдел видят по
     * своему reports.view, без него сюда не попадают. Роут остался прежним
     * (reports.material-dynamics), middleware can:view-general-reports снят с него
     * в пользу этой явной проверки.
     */
    public function materialDynamicsData(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('view-general-reports') || $user->hasPermission('reports.view'), 403);

        [$from, $to] = $this->parseRange($request);
        return response()->json($this->materialDynamics($from, $to));
    }

    /**
     * Выполнено работ за период: закрытые заявки по типам и бригадам. В каждой
     * ячейке две цифры: все закрытые заявки и, отдельно, сколько из них с актом
     * (в UI — "N (M)"). Акт есть далеко не у всех заявок (акты введены в июле
     * 2026), поэтому считаем все закрытые, а не только те, что с актом.
     *
     * Строки разделены по источнику, чтобы каждая цифра открывала ровно свой
     * список (кликабельные ячейки): обычные заявки — по типу заявки, заявки на
     * подключение (connection_requests) — отдельными строками по виду
     * (connection / switch). Заявки: status = closed, период по closed_at.
     * Для подключений берём последнее событие закрытия.
     */
    public function worksDoneData(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('view-general-reports') || $user->hasPermission('reports.view'), 403);

        [$from, $to] = $this->parseRange($request);
        $serviceType = $request->filled('service_type') ? (int) $request->service_type : null;

        $tickets = DB::table('tickets as t')
            ->join('ticket_statuses as ts', 'ts.id', '=', 't.status_id')
            ->join('ticket_types as tt', 'tt.id', '=', 't.type_id')
            ->leftJoin('brigades as b', 'b.id', '=', 't.brigade_id')
            ->where('ts.slug', 'closed')
            ->whereNull('t.deleted_at')
            ->whereBetween('t.closed_at', [$from, $to])
            ->when($serviceType, fn($q) => $q->where('t.service_type_id', $serviceType))
            ->selectRaw("tt.id as type_id, tt.name as label, b.id as brigade_id, COALESCE(b.name, 'Без бригады') as brigade_name, COUNT(*) as cnt, SUM(EXISTS(SELECT 1 FROM acts a WHERE a.ticket_id = t.id)) as with_act")
            ->groupBy('tt.id', 'tt.name', 'b.id', 'brigade_name')
            ->get();

        $requests = DB::table('connection_requests')
            ->leftJoin('brigades as b', 'b.id', '=', 'connection_requests.brigade_id')
            ->where('connection_requests.status', 'closed')
            ->whereNull('connection_requests.deleted_at')
            ->whereBetween(DB::raw(ConnectionRequest::COMPLETED_AT_SQL), [$from, $to])
            ->when($serviceType, fn($q) => $q->where('connection_requests.service_type_id', $serviceType))
            ->selectRaw("connection_requests.kind as kind, b.id as brigade_id, COALESCE(b.name, 'Без бригады') as brigade_name, COUNT(*) as cnt, SUM(EXISTS(SELECT 1 FROM acts a WHERE a.connection_request_id = connection_requests.id)) as with_act")
            ->groupBy('connection_requests.kind', 'b.id', 'brigade_name')
            ->get();

        $brigades = [];
        $rows     = [];
        $total    = ['all' => 0, 'act' => 0];

        $add = function (string $rowKey, array $rowMeta, $r) use (&$brigades, &$rows, &$total) {
            $bKey = $r->brigade_id ?? 0;
            $all  = (int) $r->cnt;
            $act  = (int) $r->with_act;

            $brigades[$bKey] ??= ['key' => $bKey, 'name' => $r->brigade_name, 'all' => 0, 'act' => 0];
            $brigades[$bKey]['all'] += $all;
            $brigades[$bKey]['act'] += $act;

            $rows[$rowKey] ??= $rowMeta + ['all' => 0, 'act' => 0, 'by_brigade' => []];
            $rows[$rowKey]['all'] += $all;
            $rows[$rowKey]['act'] += $act;
            $cell = $rows[$rowKey]['by_brigade'][$bKey] ?? ['all' => 0, 'act' => 0];
            $rows[$rowKey]['by_brigade'][$bKey] = ['all' => $cell['all'] + $all, 'act' => $cell['act'] + $act];

            $total['all'] += $all;
            $total['act'] += $act;
        };

        foreach ($tickets as $r) {
            $add('t' . $r->type_id, ['key' => 't' . $r->type_id, 'label' => $r->label, 'source' => 'ticket', 'type_id' => (int) $r->type_id, 'kind' => null], $r);
        }
        foreach ($requests as $r) {
            $label = $r->kind === 'switch' ? 'Перекл. на PON (заявки на подключение)' : 'Подключение (заявки на подключение)';
            $add('c' . $r->kind, ['key' => 'c' . $r->kind, 'label' => $label, 'source' => 'request', 'type_id' => null, 'kind' => $r->kind], $r);
        }

        // Слияние строк, которые по сути одна и та же работа, заведённая
        // разными путями:
        //  - "Подключение" (заявка) + заявка на подключение kind=connection
        //  - "Перекл. на PON" (заявка) + заявка на подключение kind=switch
        // Это РАЗНЫЕ источники (tickets vs connection_requests) — объединённая
        // строка, как и Итого, не кликается ни по одной цифре.
        // Строка складывает ДВА источника (обычные заявки + заявки на
        // подключение) — единой ссылки на существующий раздел нет (разные
        // таблицы, разные страницы списков). По решению пользователя
        // (2026-09-29, "нужна одна ссылка, разбивать нельзя") строка остаётся
        // ОДНИМ кликом, но ведёт не на /tickets или /connection-requests, а
        // открывает объединённый список прямо на этой странице (см.
        // worksDoneDetailData() ниже и WorkDoneReport.vue) — сохраняем
        // type_id/kind источников, чтобы было чем его отфильтровать.
        $mergeCrossSource = function (string $ticketKey, string $requestKey, string $label, string $typeId, string $kind) use (&$rows) {
            if (!isset($rows[$ticketKey]) && !isset($rows[$requestKey])) return;
            $a = $rows[$ticketKey] ?? ['all' => 0, 'act' => 0, 'by_brigade' => []];
            $b = $rows[$requestKey] ?? ['all' => 0, 'act' => 0, 'by_brigade' => []];
            $byBrigade = $a['by_brigade'];
            foreach ($b['by_brigade'] as $bk => $cell) {
                $ex = $byBrigade[$bk] ?? ['all' => 0, 'act' => 0];
                $byBrigade[$bk] = ['all' => $ex['all'] + $cell['all'], 'act' => $ex['act'] + $cell['act']];
            }
            unset($rows[$ticketKey], $rows[$requestKey]);
            $rows['m_' . $ticketKey] = [
                'key' => 'm_' . $ticketKey, 'label' => $label, 'source' => 'merged',
                'type_id' => $typeId, 'kind' => $kind,
                'all' => $a['all'] + $b['all'], 'act' => $a['act'] + $b['act'], 'by_brigade' => $byBrigade,
            ];
        };
        $mergeCrossSource('t1', 'cconnection', 'Подключение', '1', 'connection');
        $mergeCrossSource('t10', 'cswitch', 'Перекл. на PON', '10', 'switch');

        // "Восстановление" + "Восстановление+замена кабеля" — ОБА обычные
        // заявки (один источник), поэтому строка остаётся кликабельной:
        // type_id хранит список через запятую, TicketController/ActController
        // понимают его как IN(...) наравне с одиночным id.
        $mergeSameSource = function (array $keys, string $label, string $typeIds) use (&$rows) {
            $present = array_values(array_filter($keys, fn($k) => isset($rows[$k])));
            if (!$present) return;
            $all = 0; $act = 0; $byBrigade = [];
            foreach ($present as $k) {
                $all += $rows[$k]['all'];
                $act += $rows[$k]['act'];
                foreach ($rows[$k]['by_brigade'] as $bk => $cell) {
                    $ex = $byBrigade[$bk] ?? ['all' => 0, 'act' => 0];
                    $byBrigade[$bk] = ['all' => $ex['all'] + $cell['all'], 'act' => $ex['act'] + $cell['act']];
                }
                unset($rows[$k]);
            }
            $rows['m_' . $keys[0]] = [
                'key' => 'm_' . $keys[0], 'label' => $label, 'source' => 'ticket',
                'type_id' => $typeIds, 'kind' => null,
                'all' => $all, 'act' => $act, 'by_brigade' => $byBrigade,
            ];
        };
        $mergeSameSource(['t3', 't8'], 'Восстановление', '3,8');

        // Обычные заявки (включая однотипные слияния) — по убыванию вместе,
        // заявки на подключение — отдельным блоком в конце (после кросс-
        // источникового слияния там, как правило, ничего не остаётся).
        $ticketRows  = array_values(array_filter($rows, fn($x) => in_array($x['source'], ['ticket', 'merged'], true)));
        $requestRows = array_values(array_filter($rows, fn($x) => $x['source'] === 'request'));
        usort($ticketRows,  fn($x, $y) => $y['all'] <=> $x['all']);
        usort($requestRows, fn($x, $y) => $y['all'] <=> $x['all']);

        $brigades = array_values($brigades);
        usort($brigades, fn($x, $y) => $y['all'] <=> $x['all']);

        return response()->json([
            'rows'             => array_merge($ticketRows, $requestRows),
            'brigades'         => $brigades,
            'total'            => $total,
            'period'           => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'closed_status_id' => (int) DB::table('ticket_statuses')->where('slug', 'closed')->value('id'),
            'service_type'     => $serviceType,
            'service_types'    => DB::table('service_types')->orderBy('id')->get(['id', 'name']),
        ]);
    }

    /**
     * Объединённый список для строк "Выполнено работ", которые складывают
     * ДВА источника (обычные заявки + заявки на подключение) — "Подключение"
     * и "Перекл. на PON". У суммы нет единой ссылки на существующий раздел
     * (разные таблицы, разные страницы списков), поэтому по просьбе
     * пользователя (2026-09-29, "нужна одна ссылка, разбивать нельзя")
     * сделан отдельный объединённый список прямо здесь, без ухода на
     * /tickets или /connection-requests.
     */
    public function worksDoneDetailData(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('view-general-reports') || $user->hasPermission('reports.view'), 403);

        $data = $request->validate([
            'type_id'      => 'nullable|string',   // "1" или "3,8" — как в самой таблице отчёта
            'kind'         => 'nullable|string',
            'closed_from'  => 'required|date',
            'closed_to'    => 'required|date',
            'brigade'      => 'nullable|string',   // id бригады либо "none"
            'service_type' => 'nullable|integer',
        ]);

        $from = $data['closed_from'] . ' 00:00:00';
        $to   = $data['closed_to']   . ' 23:59:59';
        $brigade     = $data['brigade'] ?? null;
        $serviceType = $data['service_type'] ?? null;

        $rows = collect();

        if (!empty($data['type_id'])) {
            $typeIds = explode(',', $data['type_id']);
            $tickets = \App\Models\Ticket::with(['address', 'brigade', 'act', 'type'])
                ->whereHas('status', fn($q) => $q->where('slug', 'closed'))
                ->whereIn('type_id', $typeIds)
                ->whereBetween('closed_at', [$from, $to])
                ->when($serviceType, fn($q) => $q->where('service_type_id', $serviceType))
                ->when($brigade, fn($q) => $brigade === 'none' ? $q->whereNull('brigade_id') : $q->where('brigade_id', $brigade))
                ->orderByDesc('closed_at')
                ->limit(500)
                ->get();

            foreach ($tickets as $t) {
                $rows->push([
                    'source'      => 'ticket',
                    'id'          => $t->id,
                    'number'      => $t->number,
                    'type_name'   => $t->type?->name,
                    'address'     => $t->full_address,
                    'closed_at'   => $t->closed_at?->toIso8601String(),
                    'brigade_name'=> $t->brigade?->name ?? 'Без бригады',
                    'act_id'      => $t->act?->id,
                    'act_number'  => $t->act?->number,
                ]);
            }
        }

        if (!empty($data['kind'])) {
            $requests = ConnectionRequest::with(['brigade', 'act'])
                ->select('connection_requests.*')
                ->selectRaw(ConnectionRequest::COMPLETED_AT_SQL . ' AS completed_at')
                ->withCasts(['completed_at' => 'datetime'])
                ->where('kind', $data['kind'])
                ->where('status', 'closed')
                ->whereBetween(DB::raw(ConnectionRequest::COMPLETED_AT_SQL), [$from, $to])
                ->when($serviceType, fn($q) => $q->where('service_type_id', $serviceType))
                ->when($brigade, fn($q) => $brigade === 'none' ? $q->whereNull('brigade_id') : $q->where('brigade_id', $brigade))
                ->orderByDesc('completed_at')
                ->limit(500)
                ->get();

            foreach ($requests as $r) {
                $rows->push([
                    'source'      => 'request',
                    'id'          => $r->id,
                    'number'      => null,
                    'type_name'   => $r->kind === 'switch' ? 'Перекл. на PON (заявка на подключение)' : 'Подключение (заявка на подключение)',
                    'address'     => $r->address_string,
                    'closed_at'   => $r->completed_at?->toIso8601String(),
                    'brigade_name'=> $r->brigade?->name ?? 'Без бригады',
                    'act_id'      => $r->act?->id,
                    'act_number'  => $r->act?->number,
                ]);
            }
        }

        $rows = $rows->sortByDesc('closed_at')->values();

        return response()->json([
            'rows'     => $rows,
            'total'    => $rows->count(),
            'truncated' => $rows->count() >= 500,
        ]);
    }

    public function distributionData(Request $request)
    {
        [$from, $to] = $this->parseRange($request);
        $territoryId = $request->filled('territory_id') ? (int)$request->get('territory_id') : null;
        return response()->json($this->distribution($from, $to, $territoryId));
    }

    public function callStatsData(Request $request)
    {
        [$from, $to] = $this->parseRange($request);
        $queueKey = $request->input('queue', 'techsupport');
        return response()->json($this->callStats($from, $to, $queueKey) + [
            'queues' => collect(config('pbx_queues', []))
                ->map(fn($q, $k) => ['key' => $k, 'label' => $q['label']])->values(),
        ]);
    }

    public function operatorLoadData(Request $request)
    {
        [$from, $to] = $this->parseRange($request);
        $queueKey = $request->input('queue', 'techsupport');
        return response()->json($this->operatorLoad($from, $to, $queueKey));
    }

    /**
     * Сводный отчёт по бригадам (2026-09-11, заменил разрозненные "Нагрузка
     * бригад" + "Соблюдение сроков"): закрытые заявки, сроки, расход
     * материалов и нагрузка нормализованная на человеко-дни из графика
     * бригад (brigade_schedules — реальная явка, а не штатная численность,
     * см. память project-brigade-schedule-rework про плавающие выходные).
     *
     * Reopen-rate сюда сознательно НЕ включён — по словам пользователя,
     * бригадиры чаще переоткрывают заявку из-за ошибки при заполнении формы
     * закрытия, а не из-за реальной недоделанной работы, так что общий
     * счётчик переоткрытий вводил бы в заблуждение, а не отражал качество.
     */
    private function brigadeEfficiency(Carbon $from, Carbon $to): array
    {
        $closed = DB::table('tickets as t')
            ->join('ticket_statuses as ts', 't.status_id', '=', 'ts.id')
            ->whereNotNull('t.brigade_id')
            ->where('ts.is_final', 1)
            ->whereBetween('t.closed_at', [$from, $to])
            ->whereNull('t.deleted_at')
            ->selectRaw('
                t.brigade_id,
                COUNT(*) as closed,
                SUM(t.scheduled_at IS NOT NULL) as with_schedule,
                SUM(t.scheduled_at IS NOT NULL AND t.closed_at <= t.scheduled_at) as on_time,
                SUM(t.scheduled_at IS NOT NULL AND t.closed_at > t.scheduled_at) as overdue,
                AVG(TIMESTAMPDIFF(HOUR, t.created_at, t.closed_at)) as avg_hours
            ')
            ->groupBy('t.brigade_id')
            ->get()
            ->keyBy('brigade_id');

        $materials = DB::table('act_materials as tm')
            ->join('acts as a', 'tm.act_id', '=', 'a.id')
            ->join('tickets as t', 'a.ticket_id', '=', 't.id')
            ->whereNotNull('t.brigade_id')
            ->whereNull('t.deleted_at')
            ->whereBetween('tm.created_at', [$from, $to])
            ->selectRaw('t.brigade_id, SUM(tm.quantity * tm.price_at_time) as amount')
            ->groupBy('t.brigade_id')
            ->pluck('amount', 'brigade_id');

        // Человеко-дни — реальная явка по графику (work), не штатная численность,
        // поэтому корректно учитывает отпуска/больничные/неполный состав.
        $manDays = DB::table('brigade_schedules')
            ->where('status', 'work')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('brigade_id, COUNT(*) as days')
            ->groupBy('brigade_id')
            ->pluck('days', 'brigade_id');

        $brigades = DB::table('brigades')->orderBy('name')->get(['id', 'name']);

        $rows = $brigades->map(function ($b) use ($closed, $materials, $manDays) {
            $c = $closed->get($b->id);
            $closedCount  = (int)($c->closed ?? 0);
            $withSchedule = (int)($c->with_schedule ?? 0);
            $onTime       = (int)($c->on_time ?? 0);
            $overdue      = (int)($c->overdue ?? 0);
            $days         = (int)($manDays->get($b->id) ?? 0);
            $amount       = (float)($materials->get($b->id) ?? 0);

            return [
                'brigade_id'      => $b->id,
                'brigade'         => $b->name,
                'closed'          => $closedCount,
                'on_time'         => $onTime,
                'overdue'         => $overdue,
                'pct_on_time'     => $withSchedule > 0 ? round(100 * $onTime / $withSchedule, 1) : null,
                'man_days'        => $days,
                'per_man_day'     => $days > 0 ? round($closedCount / $days, 2) : null,
                'material_cost'   => round($amount, 2),
                'cost_per_ticket' => $closedCount > 0 ? round($amount / $closedCount, 2) : null,
                'avg_hours'       => $c && $c->avg_hours !== null ? round((float)$c->avg_hours, 1) : null,
            ];
        })->sortByDesc('closed')->values();

        $totalClosed   = $rows->sum('closed');
        $totalOnTime   = $rows->sum('on_time');
        $totalOverdue  = $rows->sum('overdue');
        $totalManDays  = $rows->sum('man_days');
        $totalMaterial = $rows->sum('material_cost');
        $withSchedule  = $totalOnTime + $totalOverdue;

        return [
            'rows'    => $rows->toArray(),
            'summary' => [
                'closed'        => (int)$totalClosed,
                'pct_on_time'   => $withSchedule > 0 ? round(100 * $totalOnTime / $withSchedule, 1) : null,
                'material_cost' => round($totalMaterial, 2),
                'per_man_day'   => $totalManDays > 0 ? round($totalClosed / $totalManDays, 2) : null,
            ],
        ];
    }

    /**
     * Территории (2026-09-11): к сырому числу обращений добавлена
     * нормализация на количество адресов территории — иначе крупная
     * территория всегда выглядит "самой проблемной" просто за счёт размера.
     * Число адресов не зависит от периода (текущий размер территории), в
     * отличие от заявок.
     */
    private function territoryFrequency(Carbon $from, Carbon $to): array
    {
        $rows = DB::table('tickets as t')
            ->join('addresses as a', 't.address_id', '=', 'a.id')
            ->join('territories as ter', 'a.territory_id', '=', 'ter.id')
            ->whereBetween('t.created_at', [$from, $to])
            ->whereNull('t.deleted_at')
            ->selectRaw('ter.id as territory_id, ter.name as territory, COUNT(*) as total')
            ->groupBy('ter.id', 'ter.name')
            ->orderByDesc('total')
            ->get();

        $addressCounts = DB::table('addresses')
            ->whereNotNull('territory_id')
            ->selectRaw('territory_id, COUNT(*) as cnt')
            ->groupBy('territory_id')
            ->pluck('cnt', 'territory_id');

        $labels = [];
        $values = [];
        $addresses = [];
        $per100 = [];

        foreach ($rows as $r) {
            $addrCnt = (int)($addressCounts->get($r->territory_id) ?? 0);
            $labels[]    = $r->territory;
            $values[]    = (int)$r->total;
            $addresses[] = $addrCnt;
            $per100[]    = $addrCnt > 0 ? round($r->total / $addrCnt * 100, 2) : null;
        }

        return [
            'labels'    => $labels,
            'values'    => $values,
            'addresses' => $addresses,
            'per100'    => $per100,
        ];
    }

    private function materialDynamics(Carbon $from, Carbon $to): array
    {
        $union = DB::table('act_materials as tm')
            ->join('acts as a', 'tm.act_id', '=', 'a.id')
            ->join('tickets as t', 'a.ticket_id', '=', 't.id')
            ->whereBetween('tm.created_at', [$from, $to])
            ->whereNull('t.deleted_at')
            ->selectRaw('tm.created_at, tm.material_name, tm.material_code, tm.material_unit, tm.quantity, tm.price_at_time')
            ->unionAll(
                DB::table('connection_request_materials as crm')
                    ->join('connection_requests as cr', 'crm.connection_request_id', '=', 'cr.id')
                    ->whereBetween('crm.created_at', [$from, $to])
                    ->selectRaw('crm.created_at, crm.material_name, crm.material_code, crm.material_unit, crm.quantity, crm.price_at_time')
            );

        $weekly = DB::table(DB::raw("({$union->toSql()}) as all_materials"))
            ->mergeBindings($union)
            ->selectRaw('
                YEARWEEK(created_at, 1) as week_key,
                DATE_FORMAT(MIN(created_at), "%d.%m") as week_label,
                ROUND(SUM(quantity), 2) as qty,
                ROUND(SUM(quantity * price_at_time), 2) as amount
            ')
            ->groupBy('week_key')
            ->orderBy('week_key')
            ->get();

        $union2 = DB::table('act_materials as tm')
            ->join('acts as a', 'tm.act_id', '=', 'a.id')
            ->join('tickets as t', 'a.ticket_id', '=', 't.id')
            ->whereBetween('tm.created_at', [$from, $to])
            ->whereNull('t.deleted_at')
            ->selectRaw('tm.material_name, tm.material_code, tm.material_unit, tm.quantity, tm.price_at_time')
            ->unionAll(
                DB::table('connection_request_materials as crm')
                    ->join('connection_requests as cr', 'crm.connection_request_id', '=', 'cr.id')
                    ->whereBetween('crm.created_at', [$from, $to])
                    ->selectRaw('crm.material_name, crm.material_code, crm.material_unit, crm.quantity, crm.price_at_time')
            );

        $top = DB::table(DB::raw("({$union2->toSql()}) as all_materials"))
            ->mergeBindings($union2)
            ->selectRaw('
                material_name as name,
                material_code as code,
                material_unit as unit,
                ROUND(SUM(quantity), 2) as qty,
                ROUND(SUM(quantity * price_at_time), 2) as amount
            ')
            ->groupBy(DB::raw('COALESCE(material_code, material_name)'), 'material_name', 'material_code', 'material_unit')
            ->orderByDesc('amount')
            ->limit(10)
            ->get();

        return [
            'weekly' => [
                'labels' => $weekly->pluck('week_label')->toArray(),
                'qty'    => $weekly->pluck('qty')->map(fn($v) => (float)$v)->toArray(),
                'amount' => $weekly->pluck('amount')->map(fn($v) => (float)$v)->toArray(),
            ],
            'top' => $top->toArray(),
        ];
    }

    /**
     * Распределение заявок по типу обращения (2026-09-11: добавлен выбор
     * периода — раньше вкладка была жёстко на текущий месяц, из-за чего
     * "По дням месяца" внутри одного месяца ничего фактически не
     * агрегировало, каждое число месяца встречалось ровно один раз; теперь
     * при периоде шире месяца это честная агрегация по числам месяца. Плюс
     * необязательный фильтр по территории.
     */
    private function distribution(Carbon $from, Carbon $to, ?int $territoryId = null): array
    {
        $serviceTypes = DB::table('service_types')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'color']);

        $applyFilters = function ($query) use ($from, $to, $territoryId) {
            $query->whereBetween('t.created_at', [$from, $to])
                ->whereNull('t.deleted_at')
                ->whereNotNull('t.service_type_id');
            if ($territoryId) {
                $query->join('addresses as addr', 't.address_id', '=', 'addr.id')
                    ->where('addr.territory_id', $territoryId);
            }
            return $query;
        };

        $byDayRaw = $applyFilters(DB::table('tickets as t'))
            ->selectRaw('t.service_type_id, DAY(t.created_at) as day, COUNT(*) as cnt')
            ->groupBy('t.service_type_id', DB::raw('DAY(t.created_at)'))
            ->get()
            ->groupBy('service_type_id');

        $byDowRaw = $applyFilters(DB::table('tickets as t'))
            ->selectRaw('t.service_type_id, DAYOFWEEK(t.created_at) as dow, COUNT(*) as cnt')
            ->groupBy('t.service_type_id', DB::raw('DAYOFWEEK(t.created_at)'))
            ->get()
            ->groupBy('service_type_id');

        $dayLabels = range(1, 31);
        $dowOrder  = [2, 3, 4, 5, 6, 7, 1]; // MySQL: 1=Вс,2=Пн..7=Сб
        $dowLabels = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
        $fallback  = ['#3b82f6','#ef4444','#22c55e','#f59e0b','#8b5cf6','#06b6d4','#f97316','#ec4899'];

        $byDay = [];
        $byDow = [];

        foreach ($serviceTypes as $i => $st) {
            $color = $st->color ?: $fallback[$i % count($fallback)];

            $dayData = $byDayRaw->get($st->id, collect())->keyBy('day');
            $byDay[] = [
                'name'  => $st->name,
                'color' => $color,
                'data'  => array_map(fn($d) => (int)($dayData[$d]->cnt ?? 0), $dayLabels),
            ];

            $dowData = $byDowRaw->get($st->id, collect())->keyBy('dow');
            $byDow[] = [
                'name'  => $st->name,
                'color' => $color,
                'data'  => array_map(fn($d) => (int)($dowData[$d]->cnt ?? 0), $dowOrder),
            ];
        }

        return [
            'byDay'     => ['labels' => $dayLabels, 'datasets' => $byDay],
            'byWeekday' => ['labels' => $dowLabels,  'datasets' => $byDow],
        ];
    }

    private function callStats(Carbon $from, Carbon $to, string $queueKey = 'techsupport'): array
    {
        $rows = DB::table('call_daily_stats')
            ->whereBetween('stat_date', [$from->toDateString(), $to->toDateString()])
            ->where('queue_key', $queueKey)
            ->selectRaw('
                hour,
                SUM(total_calls)                  as total_calls,
                SUM(answered)                     as answered,
                SUM(missed)                       as missed,
                ROUND(AVG(avg_wait_sec), 1)       as avg_wait_sec,
                MAX(max_wait_sec)                 as max_wait_sec,
                MAX(max_queue_depth)              as max_queue_depth,
                ROUND(AVG(avg_queue_depth), 1)    as avg_queue_depth,
                MAX(avg_operators)                as avg_operators
            ')
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->keyBy('hour');

        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $r      = $rows->get($h);
            $total  = (int)($r?->total_calls ?? 0);
            $ans    = (int)($r?->answered    ?? 0);
            $missed = (int)($r?->missed      ?? 0);
            $hours[] = [
                'hour'         => $h,
                'total'        => $total,
                'answered'     => $ans,
                'missed'       => $missed,
                'miss_rate'    => $total > 0 ? round(100 * $missed / $total, 1) : 0,
                'avg_wait'     => $r?->avg_wait_sec    !== null ? (float)$r->avg_wait_sec    : null,
                'max_wait'     => $r?->max_wait_sec    !== null ? (int)$r->max_wait_sec      : null,
                'max_queue'    => $r?->max_queue_depth !== null ? (int)$r->max_queue_depth   : null,
                'avg_queue'    => $r?->avg_queue_depth !== null ? round((float)$r->avg_queue_depth, 1) : null,
                'avg_operators'=> $r?->avg_operators   !== null ? (int)$r->avg_operators     : null,
            ];
        }

        $totalAll    = array_sum(array_column($hours, 'total'));
        $totalAns    = array_sum(array_column($hours, 'answered'));
        $totalMissed = array_sum(array_column($hours, 'missed'));
        $peakHour    = collect($hours)->sortByDesc('total')->first();
        $worstHour   = collect($hours)->where('total', '>', 2)->sortByDesc('miss_rate')->first();

        return [
            'hours'   => $hours,
            'summary' => [
                'total'       => $totalAll,
                'answered'    => $totalAns,
                'missed'      => $totalMissed,
                'answer_rate' => $totalAll > 0 ? round(100 * $totalAns / $totalAll, 1) : 0,
                'peak_hour'   => $peakHour  ? $peakHour['hour']  : null,
                'worst_hour'  => $worstHour ? $worstHour['hour'] : null,
            ],
        ];
    }

    /**
     * Оптимизация расписания операторов (2026-09-12) — для планирования смен
     * ТП нужна не картина одного дня, а типичная нагрузка на оператора по
     * часам суток за длительный период. Намеренно отдельный от callStats()
     * источник (его трогать нельзя — см. память project-reports-redesign):
     * здесь усреднение по дням честное (AVG), а не MAX как в почасовой
     * таблице выше, потому что там MAX оправдан для "что видели хотя бы
     * раз", а тут важна типичная, а не пиковая картина.
     *
     * Вердикт по часу — эвристика, не точная модель: "не хватает", если
     * очередь превышала число операторов на линии минимум в четверти дней
     * этого часа; "возможен избыток", если нагрузка на оператора (звонков/
     * оператора) заметно ниже среднечасовой по периоду и перегрузок не
     * было вовсе. Финальное решение по расписанию — за человеком.
     */
    // Erlang C (2026-09-12) — сколько операторов нужно, чтобы среднее время
    // ожидания (ASA) не превышало ERLANG_TARGET_WAIT_SEC. Длительность
    // разговора в системе нигде не фиксируется (call_daily_stats хранит
    // только время ОЖИДАНИЯ в очереди, не разговора; отдельная таблица
    // calls — это лог для привязки звонков к адресам, тоже без длительности)
    // — поэтому она берётся константой по прямой договорённости с
    // пользователем, а не из данных.
    private const ERLANG_AHT_SEC        = 180; // 3 минуты на разговор
    private const ERLANG_TARGET_WAIT_SEC = 30;  // целевое среднее время ожидания

    // Erlang B через рекурсию Эрланга — устойчиво к большим N (без факториалов,
    // которые быстро переполнили бы float). B(0,A)=1, B(n,A)=A*B(n-1,A)/(n+A*B(n-1,A)).
    private function erlangB(float $a, int $n): float
    {
        $b = 1.0;
        for ($i = 1; $i <= $n; $i++) {
            $b = ($a * $b) / ($i + $a * $b);
        }
        return $b;
    }

    // Erlang C выражается через Erlang B — стандартный приём, тот же результат,
    // что и "напрямую" по формуле Erlang C, но без риска деления факториалов.
    private function erlangC(float $a, int $n): float
    {
        if ($n <= $a) return 1.0; // система нестабильна -- очередь ждёт с вероятностью 1
        $b = $this->erlangB($a, $n);
        return $b / (1 - ($a / $n) * (1 - $b));
    }

    // Минимальное число операторов N, при котором среднее время ожидания
    // (Pwait * AHT / (N - A)) не превышает целевое. Перебор снизу вверх —
    // N всегда небольшое (единицы-десятки), перебор быстрее любой аналитики.
    private function erlangRequiredOperators(float $callsPerHour): int
    {
        if ($callsPerHour <= 0) return 1; // линия открыта -- минимум один дежурный

        $a = $callsPerHour * self::ERLANG_AHT_SEC / 3600; // нагрузка в Эрлангах
        $n = (int) floor($a) + 1; // минимум для стабильности очереди (N > A)
        $maxN = $n + 200; // защита от бесконечного цикла на аномальных данных

        while ($n <= $maxN) {
            $c   = $this->erlangC($a, $n);
            $asa = $c > 0 ? ($c * self::ERLANG_AHT_SEC) / ($n - $a) : 0;
            if ($asa <= self::ERLANG_TARGET_WAIT_SEC) {
                return $n;
            }
            $n++;
        }
        return $maxN; // не должно происходить в реальных диапазонах нагрузки
    }

    private function operatorLoad(Carbon $from, Carbon $to, string $queueKey = 'techsupport'): array
    {
        $rows = DB::table('call_daily_stats')
            ->whereBetween('stat_date', [$from->toDateString(), $to->toDateString()])
            ->where('queue_key', $queueKey)
            ->selectRaw('
                hour,
                COUNT(*) as days,
                ROUND(AVG(avg_operators), 2) as avg_operators,
                ROUND(AVG(total_calls), 2) as avg_calls,
                SUM(total_calls) as calls_sum,
                SUM(missed) as missed_sum,
                SUM(CASE WHEN avg_operators > 0 AND max_queue_depth > avg_operators THEN 1 ELSE 0 END) as overload_days
            ')
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->keyBy('hour');

        // Среднечасовая нагрузка на оператора по всем часам с операторами —
        // точка отсчёта, относительно которой час считается "тихим".
        $ratios = [];
        foreach ($rows as $r) {
            if ((float)$r->avg_operators > 0) {
                $ratios[] = (float)$r->avg_calls / (float)$r->avg_operators;
            }
        }
        $baseline = count($ratios) > 0 ? array_sum($ratios) / count($ratios) : null;

        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $r = $rows->get($h);
            $days = $r ? (int)$r->days : 0;

            if ($days === 0 || (float)$r->avg_operators <= 0) {
                $hours[] = [
                    'hour' => $h, 'days' => $days, 'avg_operators' => null, 'avg_calls' => null,
                    'calls_per_operator' => null, 'miss_rate' => null, 'overload_pct' => null,
                    'verdict' => 'no_data', 'required_operators' => null,
                ];
                continue;
            }

            $avgOperators     = (float)$r->avg_operators;
            $avgCalls         = (float)$r->avg_calls;
            $callsPerOperator = round($avgCalls / $avgOperators, 2);
            $missRate         = $r->calls_sum > 0 ? round(100 * $r->missed_sum / $r->calls_sum, 1) : 0;
            $overloadPct      = round(100 * $r->overload_days / $days, 1);

            // "Избыток" не применим при 1 операторе — это обязательный дежурный
            // минимум (ночью всегда должен быть хотя бы один), сокращать
            // дальше некуда физически, независимо от того, насколько тихо.
            $verdict = 'balanced';
            if ($overloadPct >= 25) {
                $verdict = 'understaffed';
            } elseif ($avgOperators >= 2 && $baseline !== null && $callsPerOperator <= 0.4 * $baseline && $overloadPct == 0) {
                $verdict = 'overstaffed';
            }

            $hours[] = [
                'hour'               => $h,
                'days'               => $days,
                'avg_operators'      => round($avgOperators, 1),
                'avg_calls'          => round($avgCalls, 1),
                'calls_per_operator' => $callsPerOperator,
                'miss_rate'          => $missRate,
                'overload_pct'       => $overloadPct,
                'verdict'            => $verdict,
                'required_operators' => $this->erlangRequiredOperators($avgCalls),
            ];
        }

        return [
            'hours'        => $hours,
            'baseline'     => $baseline !== null ? round($baseline, 2) : null,
            'understaffed' => array_values(array_filter($hours, fn($h) => $h['verdict'] === 'understaffed')),
            'overstaffed'  => array_values(array_filter($hours, fn($h) => $h['verdict'] === 'overstaffed')),
        ];
    }

    /**
     * Отчёт "Speedtest" (вкладка Отчёты): результаты внутреннего speedtest
     * speed.vega8.ru за период -- сводка, средняя скорость по дням и таблица
     * последних результатов (до 2000). Данные приходят по API (SpeedtestController).
     */
    /**
     * Источники привлечения (2026-11-17): ответ абонента на вопрос "откуда вы
     * о нас узнали", задаётся оператором при создании заявки на подключение
     * вручную. Заявки с сайта (source=website) создаются без участия
     * оператора -- поле у них пустое, группируются строкой "Не указано".
     * Конверсия = закрытые (успешно подключены) / все заявки с этим
     * источником, период -- по дате создания заявки.
     */
    /**
     * Отчёт "Подключения": матрица территория x статус за период (по дате
     * создания заявки, как и referralSourceData). territory_id берётся прямо
     * с connection_requests (колонка на самой заявке, не через address) --
     * заявки с сайта без простановленной территории оператором попадают в
     * отдельную строку "Без территории" (см. память
     * project-website-connection-intake).
     */
    public function connectionRequestsData(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('view-general-reports') || $user->hasPermission('reports.view'), 403);

        [$from, $to] = $this->parseRange($request);

        // pending разбит на два подстатуса по feasibility -- та же логика, что и в бейдже/фильтре
        // на самой странице Подключений (statusLabel()/STATUS_OPTIONS) -- это разные этапы работы
        // с заявкой, не один статус "pending" в отчёте смешивал бы их в одном числе.
        $statuses = ['pending_tech', 'pending_callback', 'scheduled', 'closed', 'rejected', 'cancelled'];

        $raw = DB::table('connection_requests')
            ->whereNull('deleted_at')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("
                territory_id,
                CASE
                    WHEN status = 'pending' AND feasibility IS NULL THEN 'pending_tech'
                    WHEN status = 'pending' THEN 'pending_callback'
                    ELSE status
                END as status_key,
                COUNT(*) as total
            ")
            ->groupBy('territory_id', 'status_key')
            ->get();

        $territoryNames = DB::table('territories')->pluck('name', 'id');

        $byTerritory = [];
        foreach ($raw as $r) {
            $key = $r->territory_id ?? 0;
            if (!isset($byTerritory[$key])) {
                $byTerritory[$key] = [
                    'territory_id' => $r->territory_id,
                    'label'        => $r->territory_id ? ($territoryNames[$r->territory_id] ?? '?') : 'Без территории',
                    'total'        => 0,
                ];
                foreach ($statuses as $s) {
                    $byTerritory[$key][$s] = 0;
                }
            }
            $byTerritory[$key][$r->status_key] = (int) $r->total;
            $byTerritory[$key]['total'] += (int) $r->total;
        }

        $rows = collect($byTerritory)->values()->sort(function ($a, $b) {
            if (($a['territory_id'] === null) !== ($b['territory_id'] === null)) {
                return $a['territory_id'] === null ? 1 : -1;
            }
            return strcmp($a['label'], $b['label']);
        })->values();

        $totals = ['total' => 0];
        foreach ($statuses as $s) {
            $totals[$s] = 0;
        }
        foreach ($rows as $r) {
            foreach ($statuses as $s) {
                $totals[$s] += $r[$s];
            }
            $totals['total'] += $r['total'];
        }

        return response()->json([
            'rows'     => $rows,
            'totals'   => $totals,
            'statuses' => $statuses,
            'period'   => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function referralSourceData(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('view-general-reports') || $user->hasPermission('reports.view'), 403);

        [$from, $to] = $this->parseRange($request);

        $rows = DB::table('connection_requests')
            ->whereNull('deleted_at')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("
                COALESCE(referral_source, 'unknown') as source_key,
                COUNT(*) as total,
                SUM(status = 'closed') as closed,
                SUM(status IN ('rejected', 'cancelled')) as lost
            ")
            ->groupBy('source_key')
            ->get();

        $labels = \App\Models\ReferralSource::pluck('label', 'key')->all();

        $result = $rows->map(function ($r) use ($labels) {
            $total  = (int) $r->total;
            $closed = (int) $r->closed;
            return [
                'key'        => $r->source_key,
                'label'      => $labels[$r->source_key] ?? 'Не указано',
                'total'      => $total,
                'closed'     => $closed,
                'lost'       => (int) $r->lost,
                'conversion' => $total > 0 ? round(100 * $closed / $total, 1) : null,
            ];
        })->sortByDesc('total')->values();

        $totalAll    = (int) $result->sum('total');
        $totalClosed = (int) $result->sum('closed');

        return response()->json([
            'rows'   => $result,
            'total'  => [
                'total'      => $totalAll,
                'closed'     => $totalClosed,
                'conversion' => $totalAll > 0 ? round(100 * $totalClosed / $totalAll, 1) : null,
            ],
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function speedtestData(Request $request)
    {
        [$from, $to] = $this->parseRange($request);

        $base = DB::table('speedtest_results')->whereBetween('created_at', [$from, $to]);

        $agg = (clone $base)->selectRaw(
            'COUNT(*) n, COUNT(DISTINCT client_ip) ips, AVG(download_mbps) dl, AVG(upload_mbps) ul, AVG(ping_ms) ping, AVG(jitter_ms) jit'
        )->first();

        $median = function (string $col) use ($base) {
            $v = (clone $base)->orderBy($col)->pluck($col)->map(fn ($x) => (float) $x)->all();
            $c = count($v);
            if ($c === 0) return null;
            return $c % 2 ? $v[intdiv($c, 2)] : ($v[$c / 2 - 1] + $v[$c / 2]) / 2;
        };

        $daily = (clone $base)
            ->selectRaw('DATE(created_at) day, COUNT(*) n, AVG(download_mbps) dl, AVG(upload_mbps) ul')
            ->groupBy('day')->orderBy('day')->get()
            ->map(fn ($r) => ['day' => $r->day, 'n' => (int) $r->n, 'dl' => round((float) $r->dl, 1), 'ul' => round((float) $r->ul, 1)]);

        $rows = (clone $base)->orderByDesc('id')->limit(2000)
            ->get(['id', 'client_ip', 'download_mbps', 'upload_mbps', 'ping_ms', 'jitter_ms', 'user_agent', 'created_at'])
            ->map(fn ($r) => [
                'id'            => $r->id,
                'client_ip'     => $r->client_ip,
                'download_mbps' => (float) $r->download_mbps,
                'upload_mbps'   => (float) $r->upload_mbps,
                'ping_ms'       => $r->ping_ms !== null ? (float) $r->ping_ms : null,
                'jitter_ms'     => $r->jitter_ms !== null ? (float) $r->jitter_ms : null,
                'user_agent'    => $r->user_agent,
                'created_at'    => $r->created_at,
            ]);

        return response()->json([
            'summary' => [
                'n'          => (int) $agg->n,
                'ips'        => (int) $agg->ips,
                'dl_avg'     => $agg->n ? round((float) $agg->dl, 1) : null,
                'dl_median'  => ($m = $median('download_mbps')) !== null ? round($m, 1) : null,
                'ul_avg'     => $agg->n ? round((float) $agg->ul, 1) : null,
                'ul_median'  => ($m = $median('upload_mbps')) !== null ? round($m, 1) : null,
                'ping_avg'   => $agg->ping !== null ? round((float) $agg->ping, 1) : null,
                'jitter_avg' => $agg->jit !== null ? round((float) $agg->jit, 1) : null,
            ],
            'daily' => $daily,
            'rows'  => $rows,
        ]);
    }
}
