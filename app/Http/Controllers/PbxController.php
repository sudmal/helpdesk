<?php

namespace App\Http\Controllers;

use App\Models\{Call, Address, Ticket, QueueStat, IvrLog, DndLog, OperatorStatusLog, SystemSetting};
use App\Services\TelegramService;
use App\Services\MaxService;
use AppServicesMaxService;
use Illuminate\Http\{Request, JsonResponse};

class PbxController extends Controller
{
    private function hasValidIntegrationToken(Request $request): bool
    {
        $token = $request->bearerToken() ?? $request->input('token');
        $expected = config('services.pbx.token');

        return is_string($expected) && trim($expected) !== ''
            && is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    public function webhook(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $phone         = $this->normalizePhone($request->input('phone', ''));
        $addressString = trim($request->input('address', ''));
        // ID пользователя LanBilling (urn:api3 getAccounts/<uid>) -- нужен
        // для прямой ссылки на карточку в lan.sputnik-tele.com/#users/<uid>
        // из журнала звонков и очереди АТС.
        $lanbillingUid = $request->input('lanbilling_uid');
        $lanbillingUid = ctype_digit((string) $lanbillingUid) ? (int) $lanbillingUid : null;
        // Запасной источник имени абонента -- на случай, если lb_ivr.sh не
        // залогировал ivr_subscriber_name для этого звонка (см. lbphone.sh).
        $lanbillingName = trim((string) $request->input('subscriber_name', '')) ?: null;
        // Код блокировки ЛС LanBilling (urn:api3 getVgroups/<blocked>):
        // 0 -- активна, любой другой код -- та или иная блокировка (см.
        // IvrLog::$blockedLabels для расшифровки). Приходит с каждым звонком
        // через lbphone.sh, а не только с тех, что дошли до пункта IVR
        // "проверка баланса" (там же для этого есть IvrLog.blocked).
        $lanbillingBlocked = $request->input('lanbilling_blocked');
        $lanbillingBlocked = ctype_digit((string) $lanbillingBlocked) ? (int) $lanbillingBlocked : null;

        // Снимок живой интернет-сессии абонента на момент звонка (из
        // lbphone.sh -> getSessionsRadius по vgid). null -- данных не было
        // (старый звонок / номер не абонент интернета).
        $sessionOnline = $request->input('session_online');
        $sessionOnline = ($sessionOnline === null || $sessionOnline === '') ? null : (bool) (int) $sessionOnline;
        $sessionIp = filter_var((string) $request->input('session_ip', ''), FILTER_VALIDATE_IP) ?: null;
        $sessionRedirect = $request->input('session_redirect');
        $sessionRedirect = ($sessionRedirect === null || $sessionRedirect === '') ? null : (bool) (int) $sessionRedirect;

        if (!$phone) {
            return response()->json(['status' => 'skipped']);
        }

        if ($addressString) {
            [$addressId, $apartment] = $this->matchAddress($addressString);
        } else {
            [$addressId, $addressString, $apartment] = $this->fallbackAddress($phone);
        }

        // Донаполняем карточку адреса из звонка -- только если поле ещё
        // пустое (не перезаписываем то, что уже внесено вручную/биллинг-
        // импортом): lanbilling_name приходит из живого запроса к LanBilling
        // (lb_ivr.sh), для именных адресов типа "ООО Юкойл" это часто
        // единственный источник имени/телефона в системе.
        //
        // $addressId -- это результат matchAddress()/fallbackAddress(), а
        // они резолвят только ДОМ (первую попавшуюся запись Address на
        // building), без учёта квартиры -- квартира лежит отдельно в
        // $apartment (свой парсинг строки биллинга). Если её не найти и
        // не донаполнить именно ЕЁ запись Address, все звонки на дом будут
        // молча писать в одну "базовую" запись без квартиры, которая нигде
        // в поквартирном UI не показывается (найдено 2026-08-27: 9 звонков
        // на кв. 7/8 одного дома все ушли в address_id общей записи дома).
        if ($addressId) {
            $matchedAddress = Address::find($addressId);
            $targetAddress  = $matchedAddress;

            if ($matchedAddress && $apartment) {
                $aptAddress = Address::where('city', $matchedAddress->city)
                    ->where('street', $matchedAddress->street)
                    ->where('building', $matchedAddress->building)
                    ->where('apartment', $apartment)
                    ->first();
                if ($aptAddress) {
                    $targetAddress = $aptAddress;
                }
            }

            if ($targetAddress) {
                $dirty = false;
                if (!$targetAddress->subscriber_name && $lanbillingName) {
                    $targetAddress->subscriber_name = $lanbillingName;
                    $dirty = true;
                }
                if (!$targetAddress->phone && $phone) {
                    $targetAddress->phone = $phone;
                    $dirty = true;
                }
                if ($dirty) {
                    $targetAddress->save();
                }
            }
        }

        Call::create([
            'phone'          => $phone,
            'address_string' => $addressString ?: null,
            'apartment'      => $apartment,
            'address_id'     => $addressId,
            'lanbilling_uid'  => $lanbillingUid,
            'lanbilling_name' => $lanbillingName,
            'lanbilling_blocked' => $lanbillingBlocked,
            'session_online'   => $sessionOnline,
            'session_ip'       => $sessionIp,
            'session_redirect' => $sessionRedirect,
            'called_at'      => now(),
            'event'          => $request->input('event', 'incoming'),
            'payload'        => $request->except('token'),
        ]);

        return response()->json(['status' => 'ok', 'address_id' => $addressId]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $phone = $this->normalizePhone($request->input('phone', ''));

        if (strlen($phone) < 7) {
            return response()->json(['last_call' => null, 'tickets' => []]);
        }

        $suffix = substr($phone, -7);

        $lastCall = Call::where('phone', 'like', "%{$suffix}")
            ->with('address')
            ->latest('called_at')
            ->first();

        $tickets = Ticket::with(['address', 'status', 'type'])
            ->where('phone', 'like', "%{$suffix}")
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn($t) => [
                'id'         => $t->id,
                'number'     => $t->number,
                'address'    => $t->address?->full_address,
                'address_id' => $t->address_id,
                'apartment'  => $t->apartment,
                'type'       => $t->type?->name,
                'status'     => $t->status?->name,
                'date'       => $t->scheduled_at?->format('d.m.Y'),
            ]);

        $addr = $lastCall?->address;

        return response()->json([
            'last_call' => $lastCall ? [
                'called_at'      => $lastCall->called_at->format('d.m.Y H:i'),
                'address_string' => $lastCall->address_string,
                'apartment'      => $lastCall->apartment,
                'address'        => $addr ? [
                    'id'           => $addr->id,
                    'territory_id' => $addr->territory_id,
                    'label'        => $addr->full_address,
                    'full_address' => $addr->full_address,
                ] : null,
            ] : null,
            'tickets' => $tickets,
        ]);
    }

    // Парсинг строки биллинга: "кв-л Железнодорожный дом 15 кв 63"
    // Возвращает [address_id|null, apartment|null]
    private function matchAddress(string $raw): array
    {
        $apartment = null;
        if (preg_match('/\bкв[\.\s]+(\S+)/iu', $raw, $a)) {
            $apartment = $a[1];
        }

        if (!preg_match('/^(.+?)\s+дом\s+(\S+)/iu', $raw, $m)) {
            return [null, $apartment];
        }

        $street   = trim($m[1]);
        $building = trim($m[2]);

        // Strip common prefixes (ул, кв-л, пр-т, etc.) before matching
        $streetClean = preg_replace(
            '/^(ул\.?\s*|кв-л\.?\s*|кв\.?л\.?\s*|квартал\s*|пр-т\.?\s*|проспект\s*|пер\.?\s*|пл\.?\s*|б-р\.?\s*|бульвар\s*|ш\.?\s*)/iu',
            '', $street
        );
        $streetClean = trim($streetClean);

        $address = Address::where('building', $building)
            ->where('street', 'like', '%' . $streetClean . '%')
            ->first();

        return [$address?->id, $apartment];
    }

    // Fallback: find address from previous calls or tickets by phone suffix
    private function fallbackAddress(string $phone): array
    {
        $suffix = substr($phone, -7);

        $prevCall = Call::where('phone', 'like', "%{$suffix}")
            ->whereNotNull('address_id')
            ->whereNotNull('address_string')
            ->latest('called_at')
            ->first();

        if ($prevCall) {
            return [$prevCall->address_id, $prevCall->address_string, $prevCall->apartment];
        }

        $ticket = Ticket::where('phone', 'like', "%{$suffix}")
            ->whereNotNull('address_id')
            ->with('address')
            ->latest()
            ->first();

        if ($ticket?->address) {
            return [$ticket->address_id, $ticket->address->full_address, $ticket->apartment];
        }

        return [null, null, null];
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7' . substr($digits, 1);
        }
        return $digits;
    }

    // ── Состояние очереди АТС ───────────────────────────────────────────

    /** Короткий ключ очереди ('techsupport'/'abonotdel', см. config/pbx_queues.php) -> реальное имя в Asterisk. По умолчанию — техподдержка (обратная совместимость со старыми ссылками/кэшем фронта). */
    private function queueNameByKey(?string $key): string
    {
        return config("pbx_queues.$key.queue_name") ?? config('pbx_queues.techsupport.queue_name');
    }

    /** Обратный поиск: реальное имя очереди в Asterisk -> короткий ключ, либо null, если очередь не в реестре. */
    private function queueKeyByName(string $queueName): ?string
    {
        foreach (config('pbx_queues', []) as $key => $q) {
            if (($q['queue_name'] ?? null) === $queueName) return $key;
        }
        return null;
    }

    public function queueStatus(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'queue'          => 'required|string|max:100',
            'waiting'        => 'required|integer|min:0',
            'talking'        => 'required|integer|min:0',
            'active_members' => 'required|integer|min:0',
            'total_members'  => 'required|integer|min:0',
            'raw'            => 'nullable|string',
            'channels_raw'   => 'nullable|string',
            'phones'         => 'nullable|array',
            'trunk'          => 'nullable|array',
        ]);

        // Статус транка на этот момент — для полоски статуса провайдера над
        // графиком "Ожидают в очереди" (Calls/Index.vue, вкладка "Очередь
        // АТС"). Потери — именно до самого дальнего хоста (вышестоящий
        // SIP-сервер оператора), не до промежуточного шлюза или своего же
        // коммутатора Феникс: это конец всего пути, самый честный индикатор
        // (см. trunk_probe.sh на MikoPBX).
        $trunk = $data['trunk'] ?? null;
        $trunkStatus  = $trunk['status'] ?? null;
        $trunkLossPct = $trunk['probe']['sip']['loss_last'] ?? null;

        QueueStat::create([
            'queue_name'     => $data['queue'],
            'waiting'        => $data['waiting'],
            'talking'        => $data['talking'],
            'active_members' => $data['active_members'],
            'total_members'  => $data['total_members'],
            'trunk_status'   => $trunkStatus,
            'trunk_loss_pct' => $trunkLossPct,
            'recorded_at'    => now(),
        ]);

        QueueStat::where('recorded_at', '<', now()->subHours(24))->delete();

        if (!empty($data['raw'])) {
            $channelsRaw = !empty($data['channels_raw']) ? base64_decode($data['channels_raw']) : '';
            $detail = $this->parseQueueOutput(base64_decode($data['raw']), $channelsRaw);
            $detail['phones'] = $data['phones'] ?? [];
            $detail['trunk']  = $data['trunk']  ?? null;
            \Cache::put('queue:detail:' . $data['queue'], $detail, 300);
            $this->trackCallEvents($data['queue'], $detail);
            $this->trackOperatorStatusLog($data['queue'], $detail);
        }

        $cmdKey = 'queue:pending_cmd:' . $data['queue'];
        $cmd = \Cache::get($cmdKey);
        if ($cmd) {
            \Cache::forget($cmdKey);
        }

        return response()->json(array_filter(['status' => 'ok', 'cmd' => $cmd]));
    }

    public function triggerCmd(Request $request): JsonResponse
    {
        $cmd     = $request->input('cmd');
        $allowed = ['pjsip_reload', 'queue_reload', 'qualify_all', 'fix_dialing'];
        if (!in_array($cmd, $allowed, true)) {
            return response()->json(['error' => 'Invalid cmd'], 422);
        }
        // Действия тут (module reload res_pjsip.so, dialplan reload, queue
        // reload all, pjsip qualify all) -- PBX-глобальные, не про конкретную
        // очередь, поэтому кнопка "Почини дозвон" переехала в общий виджет
        // на "Журнале звонков" (2026-09-28) и не передаёт queue. Без явного
        // queue шлём команду на пуллеры ВСЕХ очередей разом -- исполнится тот,
        // что успеет опросить AMI первым (обычно в течение ~15с), не ждём,
        // пока проснётся именно нужный.
        $queueParam = $request->input('queue');
        $queueNames = $queueParam
            ? [$this->queueNameByKey($queueParam)]
            : array_column(config('pbx_queues', []), 'queue_name');
        foreach ($queueNames as $queueName) {
            \Cache::put('queue:pending_cmd:' . $queueName, $cmd, 120);
        }
        return response()->json(['status' => 'ok']);
    }

    /**
     * Лёгкий снимок очереди для поллинга из сайдбара (иконка "Звонки"
     * перекрашивается по состоянию) — без истории/детализации операторов,
     * которые тянет queueHistory(), чтобы не нагружать БД частым опросом
     * с каждой открытой вкладки.
     */
    public function queueLatest(): JsonResponse
    {
        $waiting = 0;
        $talking = 0;
        $recordedAt = null;

        foreach (config('pbx_queues', []) as $q) {
            $latest = QueueStat::where('queue_name', $q['queue_name'])
                ->orderByDesc('recorded_at')->first(['waiting', 'talking', 'recorded_at']);
            if (!$latest) continue;
            $waiting += (int) $latest->waiting;
            $talking += (int) $latest->talking;
            if (!$recordedAt || $latest->recorded_at->gt($recordedAt)) $recordedAt = $latest->recorded_at;
        }

        return response()->json([
            'waiting'     => $waiting,
            'talking'     => $talking,
            'recorded_at' => $recordedAt,
        ]);
    }

    /**
     * Статус SIP-провайдера (PHOENIX) — общая для ВСЕХ очередей сущность
     * (это про сам транк, не про то, кто именно его опросил), поэтому живёт
     * отдельно от queueHistory() и рисуется в "Журнале звонков" одним общим
     * виджетом (Calls/Index.vue), а не дублируется на вкладках каждой
     * очереди. Лёгкий запрос — только нужные для полоски поля, без тяжёлого
     * таймлайна операторов/DND, который тянет queueHistory().
     */
    public function trunkHistory(Request $request): JsonResponse
    {
        $hours = min((int) $request->input('hours', 3), 24);

        $rows = QueueStat::where('recorded_at', '>=', now()->subHours($hours))
            ->whereNotNull('trunk_status')
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'trunk_status', 'trunk_loss_pct']);

        $latest = QueueStat::whereNotNull('trunk_status')
            ->orderByDesc('recorded_at')->first(['recorded_at', 'trunk_status', 'trunk_loss_pct']);

        return response()->json([
            'latest'  => $latest,
            'history' => $rows,
        ]);
    }

    public function queueHistory(Request $request): JsonResponse
    {
        $queueKey  = $request->input('queue', 'techsupport');
        $queueName = $this->queueNameByKey($queueKey);
        $hours = min((int) $request->input('hours', 3), 24);

        $query = QueueStat::where('recorded_at', '>=', now()->subHours($hours))
            ->where('queue_name', $queueName)
            ->orderBy('recorded_at');

        $rows = $query->get(['recorded_at', 'waiting', 'talking', 'active_members', 'total_members', 'trunk_status', 'trunk_loss_pct']);
        $this->attachDndCounts($rows, $hours);

        // Раньше тут "угадывалась" очередь по последней записи в QueueStat --
        // пока была одна очередь, это работало случайно; со второй очередью
        // так делать нельзя, используем именно ту, что запросили ($queueName
        // уже resolved выше).
        $latest = QueueStat::where('queue_name', $queueName)->orderByDesc('recorded_at')->first();

        $detail = \Cache::get('queue:detail:' . $queueName);
        $detail = $detail ?? ['members' => [], 'callers' => []];
        $detail['members'] = $this->attachDndStatus($detail['members'] ?? []);
        $detail['members'] = $this->attachReliableDuration($detail['members']);

        // Последняя точка графика "В DND" должна совпадать с live-статусом
        // операторов (тем же, что видно в бейджах) -- иначе, например,
        // оператор, который был в DND-стрике и потом ушёл в офлайн, ещё
        // долго висит "в DND" на графике, хотя бейдж уже корректно погас.
        if ($rows->isNotEmpty()) {
            $liveDndExts = collect($detail['members'])
                ->filter(fn($m) => ($m['dnd'] ?? false) || !empty($m['dnd_missed_since']))
                ->pluck('ext')
                ->filter()
                ->unique()
                ->sort()
                ->values();
            $lastRow = $rows->last();
            $lastRow->dnd_active     = $liveDndExts->count();
            $lastRow->dnd_extensions = $liveDndExts->all();

            // А для операторов, которые сейчас офлайн, но были в DND-стрике
            // (dnd_suppressed_since) -- убираем их из ВСЕХ точек графика с
            // этого момента и до конца окна, а не только из последней. Иначе
            // весь хвост графика продолжает честно (но вводяще в заблуждение)
            // показывать "в DND" для того, кто уже давно просто отключился.
            $suppressedSince = collect($detail['members'])
                ->filter(fn($m) => !empty($m['dnd_suppressed_since']))
                ->pluck('dnd_suppressed_since', 'ext');

            if ($suppressedSince->isNotEmpty()) {
                foreach ($rows as $row) {
                    if (empty($row->dnd_extensions)) continue;
                    $changed = false;
                    $kept = [];
                    foreach ($row->dnd_extensions as $ext) {
                        $since = $suppressedSince->get($ext);
                        if ($since && $row->recorded_at >= $since) {
                            $changed = true;
                            continue;
                        }
                        $kept[] = $ext;
                    }
                    if ($changed) {
                        $row->dnd_extensions = $kept;
                        $row->dnd_active     = count($kept);
                    }
                }
            }
        }

        $missedCalls = \App\Models\Call::where('queue_status', 'missed')
            ->where('queue_key', $queueKey)
            ->where('called_at', '>=', now()->subHours($hours))
            ->orderBy('called_at')
            ->pluck('called_at');

        $missedDnd = DndLog::where('state', 'missed_dnd')
            ->where('created_at', '>=', now()->subHours($hours))
            ->orderBy('created_at')
            ->get(['extension', 'created_at']);

        $since = now()->subHours($hours);
        $now   = now();
        // Добавочные конкретной очереди — OperatorStatusLog сам по себе не
        // знает про очереди (см. комментарий в buildOperatorTimeline), поэтому
        // белый список из реестра обязателен, иначе на таймлайне одной
        // очереди попадают номера другой.
        $allowedExts = array_map('strval', config("pbx_queues.$queueKey.extensions", []));
        $operatorTimeline = $this->buildOperatorTimeline($since, $now, $detail['members'] ?? [], $allowedExts);

        return response()->json([
            'latest'            => $latest,
            'history'           => $rows,
            'detail'            => $detail,
            'missed_calls'      => $missedCalls,
            'missed_dnd'        => $missedDnd,
            'operator_timeline' => $operatorTimeline,
            'window'            => ['from' => $since->toIso8601String(), 'to' => $now->toIso8601String()],
        ]);
    }

    /**
     * Реконструирует непрерывные отрезки статуса (offline/idle/in_call/dnd)
     * по каждому добавочному из сырых событий-переходов operator_status_logs
     * за окно [$since, $now] -- для таймлайна операторов на "Очередь АТС".
     * Список добавочных строится динамически (из логов в окне + из живого
     * снэпшота) -- не хардкодим список, чтобы новые/удалённые добавочные
     * появлялись/пропадали сами по себе.
     */
    /**
     * $allowedExts — белый список добавочных ЭТОЙ очереди (см.
     * config/pbx_queues.php). OperatorStatusLog не хранит очередь вообще —
     * только номер добавочного, поэтому без фильтра таймлайн одной очереди
     * показывал бы номера другой (замечено пользователем 2026-09-28, как
     * только Абонотдел реально заработал и его добавочные обзавелись
     * записями в том же общем логе).
     */
    private function buildOperatorTimeline(\Carbon\Carbon $since, \Carbon\Carbon $now, array $liveMembers, array $allowedExts = []): array
    {
        $initialIds = OperatorStatusLog::where('created_at', '<', $since)
            ->when($allowedExts, fn($q) => $q->whereIn('extension', $allowedExts))
            ->select('extension', \DB::raw('MAX(id) as max_id'))
            ->groupBy('extension')->pluck('max_id');
        $initialByExt = OperatorStatusLog::whereIn('id', $initialIds)->get()->keyBy('extension');

        $eventsInWindow = OperatorStatusLog::where('created_at', '>=', $since)
            ->when($allowedExts, fn($q) => $q->whereIn('extension', $allowedExts))
            ->orderBy('created_at')->get(['extension', 'status', 'created_at']);
        $eventsByExt = $eventsInWindow->groupBy('extension');

        $liveByExt = collect($liveMembers)->filter(fn($m) => !empty($m['ext']))->keyBy('ext');

        $extensions = collect($initialByExt->keys())
            ->merge($eventsInWindow->pluck('extension'))
            ->merge($liveByExt->keys())
            ->filter()->unique()->sort(SORT_NATURAL)->values();

        $segments = [];
        foreach ($extensions as $ext) {
            $segs = [];
            $cursorStatus = $initialByExt->get($ext)?->status;
            $cursorStart  = $since;
            $eventsForExt = $eventsByExt->get($ext, []);

            if ($cursorStatus === null) {
                // Нет состояния на начало окна -- либо лога вообще никогда не
                // было (свежепоявившийся добавочный или старые записи стёрлись
                // ротацией), либо это первое событие в его истории случилось
                // прямо посреди текущего окна. Раньше во втором случае участок
                // ДО первого события молча оставался пустым (не дорисовывался
                // даже фолбэком) -- полоса пропадала ровно в момент появления
                // первой же записи. Теперь: если события в окне всё-таки есть,
                // участок до первого из них считаем offline (сам факт, что
                // ротация не успела стереть НИ ОДНОЙ смены статуса, говорит,
                // что раньше добавочный скорее всего простаивал офлайн);
                // если событий нет вообще -- как и раньше, берём текущий
                // live-статус на всё окно.
                $cursorStatus = count($eventsForExt) > 0
                    ? 'offline'
                    : ($liveByExt->has($ext) ? $this->memberColor($liveByExt->get($ext)) : 'offline');
            }

            foreach ($eventsForExt as $ev) {
                $segs[] = ['status' => $cursorStatus, 'start' => $cursorStart, 'end' => $ev->created_at];
                $cursorStatus = $ev->status;
                $cursorStart  = $ev->created_at;
            }
            $segs[] = ['status' => $cursorStatus, 'start' => $cursorStart, 'end' => $now];
            $segments[$ext] = $segs;
        }

        return ['extensions' => $extensions->values()->all(), 'segments' => $segments];
    }

    /**
     * Цвет полосы таймлайна/статус-лога для оператора по его текущему
     * live-статусу -- общая логика для trackOperatorStatusLog() (запись в
     * лог при смене) и buildOperatorTimeline() (fallback, когда лога нет).
     */
    /**
     * DND по звонку (missed_dnd) больше НЕ красит статус самостоятельно
     * (2026-07-09, по решению пользователя) -- все MicroSIP принудительно
     * шлют presence, значит честный флаг $m['dnd'] всегда доступен и
     * достаточен как единственный источник цвета "dnd". missed_dnd остаётся
     * только вспомогательной информацией в бейдже (см. dndSourceLabel во
     * фронте), не триггерит график/цвет сам по себе -- один пропущенный
     * звонок растягивал DND на весь тихий промежуток до следующего звонка,
     * даже когда честный presence всё это время молчал (реальный спор
     * оператора, 112, 2026-07-09).
     */
    private function memberColor(array $m): string
    {
        $status = $m['status'] ?? 'idle';
        if ($status === 'unavailable') return 'offline';
        if ($m['dnd'] ?? false) return 'dnd';
        if ($status === 'in_call') return 'in_call';
        return 'idle'; // idle или ringing -- ringing тут переходное состояние на пару секунд
    }

    /**
     * Проставляет каждой точке истории количество операторов,
     * находившихся в DND на этот момент (dnd_active), для графика.
     */
    private function attachDndCounts($rows, int $hours): void
    {
        if ($rows->isEmpty()) return;
        $since = now()->subHours($hours);

        // Честный DND (*78/*79)
        $honestState = [];
        $initialHonest = DndLog::select('extension', \DB::raw('MAX(id) as max_id'))
            ->where('created_at', '<', $since)
            ->whereIn('state', ['on', 'off'])
            ->groupBy('extension')
            ->pluck('max_id');
        foreach (DndLog::whereIn('id', $initialHonest)->get() as $log) {
            if ($log->state === 'on') $honestState[$log->extension] = true;
        }

        // DND по звонку: серия missed_dnd, ещё не прерванная ответившим звонком
        // этого же добавочного -- считаем активной на начало окна, если
        // последний missed_dnd до $since новее последнего ответа этого добавочного.
        //
        // Нижняя граница по dnd_call_streak_timeout_min (2026-10-31) -- та же
        // настройка, что и в attachDndStatus() ниже, но раньше тут её не было
        // вообще: lastMissedBefore ловил ЛЮБОЙ missed_dnd, даже многомесячной
        // давности, и затем гонял по нему 3 exists()-запроса в диапазоне
        // "с той древней даты до $since" (до нескольких сотен мс каждый, см.
        // живой кейс -- вкладки "Очередь АТС" открывались по 4+ секунды).
        // Стрик старше таймаута в любом случае не может быть активным на
        // $since (та же проверка diffInMinutes ниже, в attachDndStatus), так
        // что такие события можно сразу не рассматривать.
        $callStreakTimeoutMin = (int) SystemSetting::get('dnd_call_streak_timeout_min', 5);
        $streakState = [];
        $lastMissedBefore = DndLog::where('created_at', '<', $since)
            ->where('created_at', '>=', $since->copy()->subMinutes($callStreakTimeoutMin))
            ->where('state', 'missed_dnd')
            ->select('extension', \DB::raw('MAX(created_at) as last_at'))
            ->groupBy('extension')
            ->get()
            ->keyBy('extension');
        foreach ($lastMissedBefore as $ext => $row0) {
            $answeredAfter = Call::where('operator_ext', $ext)
                ->where('queue_status', 'answered')
                ->where('called_at', '>', $row0->last_at)
                ->where('called_at', '<', $since)
                ->exists();
            $ringingAfter = DndLog::where('extension', $ext)
                ->where('state', 'ringing')
                ->where('created_at', '>', $row0->last_at)
                ->where('created_at', '<', $since)
                ->exists();
            $unavailableAfter = DndLog::where('extension', $ext)
                ->where('state', 'unavailable')
                ->where('created_at', '>', $row0->last_at)
                ->where('created_at', '<', $since)
                ->exists();
            if (!$answeredAfter && !$ringingAfter && !$unavailableAfter) $streakState[$ext] = true;
        }

        $dndEvents = DndLog::where('created_at', '>=', $since)
            ->whereIn('state', ['on', 'off', 'missed_dnd', 'ringing', 'unavailable'])
            ->orderBy('created_at')
            ->get(['extension', 'state', 'created_at']);

        $answeredEvents = Call::where('called_at', '>=', $since)
            ->where('queue_status', 'answered')
            ->whereNotNull('operator_ext')
            ->orderBy('called_at')
            ->get(['operator_ext', 'called_at']);

        $events = [];
        foreach ($dndEvents as $e) {
            $events[] = ['at' => $e->created_at, 'type' => $e->state, 'ext' => $e->extension];
        }
        foreach ($answeredEvents as $e) {
            $events[] = ['at' => $e->called_at, 'type' => 'answered', 'ext' => $e->operator_ext];
        }
        usort($events, fn($a, $b) => $a['at'] <=> $b['at']);

        $i = 0;
        $eventsCount = count($events);
        foreach ($rows as $row) {
            while ($i < $eventsCount && $events[$i]['at'] <= $row->recorded_at) {
                $e = $events[$i];
                if ($e['type'] === 'on') { $honestState[$e['ext']] = true; }
                elseif ($e['type'] === 'off') { unset($honestState[$e['ext']]); }
                elseif ($e['type'] === 'missed_dnd') { $streakState[$e['ext']] = true; }
                elseif ($e['type'] === 'answered') { unset($streakState[$e['ext']]); }
                elseif ($e['type'] === 'ringing') { unset($streakState[$e['ext']]); }
                elseif ($e['type'] === 'unavailable') { unset($streakState[$e['ext']]); }
                $i++;
            }
            $extensions = array_values(array_unique(array_merge(array_keys($honestState), array_keys($streakState))));
            sort($extensions);
            $row->dnd_active     = count($extensions);
            $row->dnd_extensions = $extensions;
        }
    }

    /**
     * Добавляет каждому оператору в списке текущий статус DND
     * (dnd: bool, dnd_since: время последнего включения, если сейчас в DND).
     */
    /**
     * Asterisk в "queue show" для in_call-участника в поле "last was N secs
     * ago" иногда считает не длительность ТЕКУЩЕГО разговора, а что-то
     * другое, завязанное на его собственную внутреннюю историю участника --
     * найдено 2026-07-08: у добавочного, простоявшего offline весь день,
     * первый реальный звонок показывал длительность в десятки часов.
     * Пересчитываем сами по operator_status_logs (когда реально произошёл
     * последний переход в in_call) -- этот источник уже надёжно трекается
     * для таймлайна и отчётов по сменам, доверяем ему больше, чем полю
     * Asterisk.
     */
    /**
     * Asterisk в "queue show" для "last was N secs ago" ненадёжен -- найдено
     * 2026-07-08 дважды: сперва для in_call (тащило длительность из давнего
     * простоя добавочного), потом для unavailable (показывало время с
     * последнего РЕАЛЬНОГО звонка, а не с момента ухода в offline -- у троих
     * операторов, ушедших в offline минуту назад, "Недоступен" висело
     * 20+ минут). Пересчитываем длительность ТЕКУЩЕГО статуса сами по
     * operator_status_logs для ЛЮБОГО статуса -- этот источник уже надёжно
     * трекается для таймлайна/отчётов по сменам, доверяем ему больше поля
     * Asterisk. Вызывать ПОСЛЕ attachDndStatus() -- memberColor() читает
     * $m['dnd']/$m['dnd_missed_since'], которые она проставляет.
     */
    private function attachReliableDuration(array $members): array
    {
        foreach ($members as &$m) {
            if (empty($m['ext'])) continue;

            $expectedColor = $this->memberColor($m);
            $lastLog = OperatorStatusLog::where('extension', $m['ext'])
                ->orderByDesc('id')->first();

            if ($lastLog && $lastLog->status === $expectedColor) {
                $m['secs'] = (int) round($lastLog->created_at->diffInSeconds(now()));
            }
        }
        return $members;
    }

    private function attachDndStatus(array $members): array
    {
        if (empty($members)) return $members;

        $exts = array_column($members, 'ext');
        $latestIds = DndLog::whereIn('extension', $exts)
            ->whereIn('state', ['on', 'off'])
            ->select('extension', \DB::raw('MAX(id) as max_id'))
            ->groupBy('extension')
            ->pluck('max_id');
        $latestByExt = DndLog::whereIn('id', $latestIds)->get()->keyBy('extension');

        // Последний раз, когда добавочный терял регистрацию (уходил в offline) --
        // нужно понять, не устарело ли последнее честное DND-событие (см. ниже).
        $lastOfflineByExt = OperatorStatusLog::whereIn('extension', $exts)
            ->where('status', 'offline')
            ->select('extension', \DB::raw('MAX(created_at) as last_offline_at'))
            ->groupBy('extension')
            ->pluck('last_offline_at', 'extension');

        // DND по звонку: непрерывная серия missed_dnd для добавочного, начиная
        // с первого события ПОСЛЕ его последнего реально отвеченного звонка --
        // это и есть текущий "стрик", который тянется, пока номер не ответит.
        $lastAnsweredByExt = Call::whereIn('operator_ext', $exts)
            ->where('queue_status', 'answered')
            ->select('operator_ext', \DB::raw('MAX(called_at) as last_answered_at'))
            ->groupBy('operator_ext')
            ->pluck('last_answered_at', 'operator_ext');

        // Стрик "по звонку" держится, пока не появится опровергающее событие
        // (ringing/ответ) -- но если после последнего missed_dnd долго вообще
        // НИЧЕГО не происходило (queue просто не звонила этому добавочному),
        // старый единственный промах растягивается на весь этот тихий
        // промежуток, как будто DND длился всё это время. Найдено на реальном
        // споре (2026-07-09): 112 отрицал DND, presence за это время молчал
        // (ни одного честного on/off) -- единственная улика была один
        // missed_dnd 12 минут назад. Таймаут не даёт стрику жить дольше
        // разумного без НОВОГО подтверждения.
        $callStreakTimeoutMin = (int) SystemSetting::get('dnd_call_streak_timeout_min', 5);

        // Было: один DndLog::whereIn(...)->get() без границы по дате (тянул
        // ВСЮ историю missed_dnd добавочных -- 2026-10-31, на живых данных
        // больше 10 тыс. строк на 6 добавочных, из них PHP ->groupBy()
        // собирал $streaks) + ручной перебор в PHP. $start/$last по смыслу --
        // это ровно MIN/MAX created_at после $lastAnswered, без какой-либо
        // другой логики разрыва серии -- считаем агрегатами в БД по каждому
        // добавочному (их мало, запрос по индексу (extension, created_at)
        // почти мгновенный), вместо вытягивания и группировки в PHP тысяч
        // строк. Граница (lastAnswered) и таймаут -- те же, что и раньше,
        // семантика не меняется, меняется только КАК это считается.
        $streaks = [];
        foreach ($exts as $ext) {
            $lastAnswered = $lastAnsweredByExt->get($ext);
            $agg = DndLog::where('extension', $ext)
                ->where('state', 'missed_dnd')
                ->when($lastAnswered, fn($q) => $q->where('created_at', '>', $lastAnswered))
                ->selectRaw('MIN(created_at) as start, MAX(created_at) as last')
                ->first();
            if (!$agg || $agg->start === null) continue;

            $start = \Carbon\Carbon::parse($agg->start);
            $last  = \Carbon\Carbon::parse($agg->last);
            if ($last->diffInMinutes(now()) <= $callStreakTimeoutMin) {
                $streaks[$ext] = ['start' => $start, 'last' => $last];
            }
        }

        foreach ($members as &$m) {
            $log = $latestByExt->get($m['ext'] ?? null);
            $dndFromLog = $log && $log->state === 'on';

            // Если добавочный успел уйти в offline ПОСЛЕ последнего честного
            // DND-события -- presence с тех пор не переопубликовывался (простое
            // возвращение регистрации это не триггерит), значит старый "on"
            // устарел и не отражает реальное состояние сейчас. Не тащим его
            // через весь период простоя (найдено 2026-07-08: ночная смена
            // только началась, ночник подключился после целого дня offline,
            // бейдж показывал часы DND, хотя реально включал его давно и
            // ненадолго, до ухода в offline).
            if ($dndFromLog && $log) {
                $lastOfflineAt = $lastOfflineByExt->get($m['ext'] ?? null);
                if ($lastOfflineAt && \Carbon\Carbon::parse($lastOfflineAt)->gt($log->created_at)) {
                    $dndFromLog = false;
                }
            }

            // Честный DND из presence-PUBLISH (MicroSIP) не должен маскировать
            // реальный разговор -- если оператор прямо сейчас говорит или ему
            // дозваниваются, гасим бейдж независимо от presence (тот же принцип
            // подавления, что и у DND-по-звонку ниже).
            $m['dnd']       = $dndFromLog && !in_array($m['status'] ?? null, ['in_call', 'ringing', 'unavailable'], true);
            $m['dnd_since'] = $m['dnd'] ? $log->created_at : null;

            $streak = $streaks[$m['ext'] ?? null] ?? null;

            // Подстраховка: если по свежему "queue show" (secs) видно, что
            // реальный звонок уже прошёл позже последнего missed_dnd в серии,
            // а запись в calls ещё не долетела -- гасим тоже.
            if ($streak && isset($m['secs'])) {
                $lastActivityAt = now()->subSeconds($m['secs']);
                if ($lastActivityAt->gt($streak['last'])) {
                    $streak = null;
                }
            }

            // Если оператор сейчас реально offline (Unavailable) -- DND
            // тут ни при чём, это уже не "человек сам выключил дозвон",
            // а потерянная регистрация. Показывать одновременно "Недоступен"
            // и "DND (по звонку)" вводит в заблуждение -- гасим бейдж.
            // Запоминаем начало подавленного стрика отдельно -- пригодится,
            // чтобы поправить график "В DND" за весь этот период, не
            // только последнюю точку (см. queueHistory()).
            $m['dnd_suppressed_since'] = null;
            if ($streak && ($m['status'] ?? null) === 'unavailable') {
                $m['dnd_suppressed_since'] = $streak['start'];
                $streak = null;
            }

            // Сам факт нормального звонка (Ringing) -- уже доказательство,
            // что СЕЙЧАС это не DND: честный DND отбивает мгновенным 486,
            // до состояния "звонит" дело просто не доходит. Раз дозвон
            // идёт нормально, гасим бейдж, не дожидаясь именно ответа --
            // иначе бейдж виснет часами, если звонок дошёл, но не был
            // принят по другой причине (не наша забота). in_call -- ещё более
            // сильное доказательство (уже реально разговаривает), но раньше
            // не гасило стрик -- при пересечении двух звонков почти
            // одновременно (один поймал 486, второй в этот же момент
            // отвечен) график красил "в разговоре" как DND до следующего
            // изменения статуса (найдено 2026-07-08).
            if ($streak && in_array($m['status'] ?? null, ['ringing', 'in_call'], true)) {
                $m['dnd_suppressed_since'] = $streak['start'];
                $streak = null;
            }

            // Честный presence-"off" ПОСЛЕ последнего missed_dnd в стрике --
            // прямое подтверждение, что оператор осознанно снял DND в
            // MicroSIP, а не просто дозвон пока не доказал обратное. Гасим
            // стрик сразу этим же сигналом, не дожидаясь ringing/in_call/
            // unavailable (найдено 2026-07-08: "DND по звонку" висел ещё
            // несколько минут ПОСЛЕ честного выключения DND, пока не
            // случился новый звонок).
            if ($streak && $log && $log->state === 'off' && $log->created_at->gt($streak['last'])) {
                $m['dnd_suppressed_since'] = $streak['start'];
                $streak = null;
            }

            $m['dnd_missed_since'] = $streak['start'] ?? null;
            $m['dnd_missed_at']    = $streak['last'] ?? null;
        }

        return $members;
    }

    private function trackCallEvents(string $queueName, array $detail): void
    {
        // К какой очереди относится звонок -- нужно даже для ПРОПУЩЕННЫХ
        // (operator_ext у них пустой, так что отчёты по сменам не смогут
        // понять, чья это очередь, без этого поля). Если очередь не в
        // реестре (config/pbx_queues.php) -- не подписываем звонок ничем,
        // чем гадать/подставлять чужой ключ.
        $queueKey  = $this->queueKeyByName($queueName);
        $cacheKey  = 'queue:callers_state:' . $queueName;
        $prevState = \Cache::get($cacheKey, []);

        // Приводим номер к единому формату (без "+", как в normalizePhone()) --
        // иначе звонки, попавшие в calls через этот запасной путь, не
        // подтягивают адрес/IVR из-за расхождения формата с основным вебхуком.
        $currentPhones = [];
        foreach ($detail['callers'] as $caller) {
            if ($caller['phone'] ?? null) {
                $currentPhones[$this->normalizePhone($caller['phone'])] = $caller['wait'];
            }
        }

        $inCallPhones = [];
        foreach ($detail['members'] as $member) {
            if (($member['status'] ?? '') === 'in_call' && ($member['caller_phone'] ?? null)) {
                $inCallPhones[$this->normalizePhone($member['caller_phone'])] = $member['ext'];
            }
        }

        foreach ($prevState as $phone => $state) {
            if (isset($currentPhones[$phone])) continue;

            $status      = isset($inCallPhones[$phone]) ? 'answered' : 'missed';
            $operatorExt = $inCallPhones[$phone] ?? null;

            $parts   = array_map('intval', explode(':', $state['last_wait'] ?? '0:00'));
            $waitSec = count($parts) === 3
                ? $parts[0] * 3600 + $parts[1] * 60 + $parts[2]
                : ($parts[0] * 60 + ($parts[1] ?? 0));

            $digits = preg_replace('/\D/', '', $phone);
            if (strlen($digits) === 11 && $digits[0] === '8') {
                $digits = '7' . substr($digits, 1);
            }
            $suffix = substr($digits, -7);

            $call = Call::where('phone', 'like', '%' . $suffix)
                ->where('called_at', '>=', now()->subHours(2))
                ->whereNull('queue_status')
                ->orderByDesc('called_at')
                ->first();

            if ($call) {
                $call->update([
                    'queue_status' => $status,
                    'operator_ext' => $operatorExt,
                    'wait_seconds' => $waitSec,
                    'queue_key'    => $queueKey,
                ]);
            } else {
                Call::create([
                    'phone'        => $phone,
                    'called_at'    => $state['entered_at'],
                    'event'        => 'queue',
                    'queue_status' => $status,
                    'operator_ext' => $operatorExt,
                    'wait_seconds' => $waitSec,
                    'queue_key'    => $queueKey,
                ]);
            }
        }

        $newState = [];
        foreach ($detail['callers'] as $caller) {
            $phone = $caller['phone'] ?? null;
            if (!$phone) continue;
            $phone = $this->normalizePhone($phone);
            $newState[$phone] = [
                'phone'      => $phone,
                'entered_at' => $prevState[$phone]['entered_at'] ?? now()->toIso8601String(),
                'last_wait'  => $caller['wait'],
            ];
        }

        // Звонки, принятые мгновенно (не попали в очередь)
        $prevInCallKey    = 'queue:incall_state:' . $queueName;
        $prevInCallPhones = \Cache::get($prevInCallKey, []);

        foreach ($inCallPhones as $phone => $ext) {
            // пропускаем: был в очереди (уже обработан выше) или уже был в разговоре
            if (isset($prevState[$phone]) || isset($prevInCallPhones[$phone])) continue;

            $digits = preg_replace('/\D/', '', $phone);
            if (strlen($digits) === 11 && $digits[0] === '8') {
                $digits = '7' . substr($digits, 1);
            }
            $suffix = substr($digits, -7);

            $call = Call::where('phone', 'like', '%' . $suffix)
                ->where('called_at', '>=', now()->subHours(2))
                ->whereNull('queue_status')
                ->orderByDesc('called_at')
                ->first();

            if ($call) {
                $call->update([
                    'queue_status' => 'answered',
                    'operator_ext' => $ext,
                    'wait_seconds' => 0,
                    'queue_key'    => $queueKey,
                ]);
            }
        }

        \Cache::put($prevInCallKey, $inCallPhones, 600);
        \Cache::put($cacheKey, $newState, 600);

        // Момент перехода добавочного в "Ringing" -- фиксируем как отдельное
        // событие, чтобы график "В DND" мог закрывать missed_dnd-стрик уже
        // здесь, а не ждать полного завершения разговора (queue_status=
        // answered пишется только когда звонок УЖЕ закончился -- из-за этого
        // график часами держал "в DND" тех, кто на самом деле уже разговаривал,
        // просто разговор ещё не завершился). Та же логика, что уже работает
        // в живом бейдже attachDndStatus() -- сам факт нормального дозвона
        // доказывает, что это не честный DND (тот отбивает мгновенным 486).
        $prevStatusKey  = 'queue:member_status:' . $queueName;
        $prevStatuses   = \Cache::get($prevStatusKey, []);
        $currentStatuses = [];
        foreach ($detail['members'] as $member) {
            $ext = $member['ext'] ?? null;
            if (!$ext) continue;
            $status = $member['status'] ?? null;
            $currentStatuses[$ext] = $status;
            if ($status === 'ringing' && ($prevStatuses[$ext] ?? null) !== 'ringing') {
                DndLog::create(['extension' => $ext, 'state' => 'ringing']);
            }
            // Аналогично ringing -- если добавочный ушёл в Unavailable (потерял
            // регистрацию/офлайн), это уже не "выбор оператора", а потеря связи.
            // Закрываем стрик и здесь же, как это уже делает живой бейдж
            // attachDndStatus() -- иначе график держит "В DND" человека,
            // который просто выключил телефон и никогда больше не звонил
            // (реальный случай: 220 разлогинился 2026-07-04, стрик от
            // старого missed_dnd висел бы в графике бесконечно).
            if ($status === 'unavailable' && ($prevStatuses[$ext] ?? null) !== 'unavailable') {
                DndLog::create(['extension' => $ext, 'state' => 'unavailable']);
            }
        }
        \Cache::put($prevStatusKey, $currentStatuses, 300);

        // Ротация 5 суток -- тот же inline-паттерн и тот же срок, что и у
        // OperatorStatusLog ниже (нужен для того же догона отчётов по сменам,
        // ShiftReportService::CATCH_UP_DAYS). До 2026-12-03 ротации не было вообще --
        // таблица росла бесконечно.
        DndLog::where('created_at', '<', now()->subDays(5))->delete();
    }

    /**
     * Лог статуса каждого оператора (offline/idle/in_call/dnd) для таймлайна
     * "Очередь АТС" -- пишем только при смене статуса (тот же паттерн, что и
     * ringing/unavailable выше), переиспользуем attachDndStatus() для DND
     * (не дублируем её тонкие правила подавления). Хранится только 24ч --
     * ротация тем же inline-паттерном, что и у QueueStat.
     */
    private function trackOperatorStatusLog(string $queueName, array $detail): void
    {
        if (empty($detail['members'])) return;

        $membersWithDnd = $this->attachDndStatus($detail['members']);
        $cacheKey       = 'queue:member_color:' . $queueName;
        $prevColors     = \Cache::get($cacheKey, []);
        $currentColors  = [];

        foreach ($membersWithDnd as $m) {
            $ext = $m['ext'] ?? null;
            if (!$ext) continue;

            $color = $this->memberColor($m);

            $currentColors[$ext] = $color;
            if (($prevColors[$ext] ?? null) !== $color) {
                OperatorStatusLog::create(['extension' => $ext, 'status' => $color]);
            }
        }

        \Cache::put($cacheKey, $currentColors, 300);

        // Ротация продлена с 24ч до 5 суток (2026-07-08) -- нужна как минимум
        // на глубину догона отчётов по сменам (ShiftReportService::CATCH_UP_DAYS),
        // иначе досчёт пропущенной смены за прошлые дни даст нули по
        // DND/разговору/офлайну -- сырых сегментов уже не будет.
        OperatorStatusLog::where('created_at', '<', now()->subDays(5))->delete();
    }

    private function parseQueueOutput(string $raw, string $channelsRaw = ''): array
    {
        $members           = [];
        $callers           = [];
        $inCallers         = false;
        $channelPhones     = [];
        $memberCallerPhone = [];

        if ($channelsRaw) {
            $channelInfo = [];
            foreach (explode("\n", $channelsRaw) as $line) {
                $line = rtrim($line);
                if (!$line || !preg_match('/^(\S+)\s/', $line, $cm)) continue;
                $channel = $cm[1];

                $callerId = null;
                if (preg_match('/(\S+)\s+\d{2}:\d{2}:\d{2}/', $line, $pm)) {
                    $callerId = $pm[1];
                }

                $bridgeId = null;
                if (preg_match('/\s+([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{1,})\s*$/i', $line, $bm)) {
                    $bridgeId = $bm[1];
                }

                $channelInfo[$channel] = ['callerID' => $callerId, 'bridgeID' => $bridgeId];

                // Для звонящих в очереди: канал из queue show → телефон
                if (str_contains($line, 'Queue') && preg_match('/(\+?7\d{10})\s+\d{2}:\d{2}:\d{2}/', $line, $pm)) {
                    $channelPhones[$channel] = $pm[1];
                }
            }

            // Группируем каналы по BridgeID
            $bridgeGroups = [];
            foreach ($channelInfo as $ch => $info) {
                if ($info['bridgeID']) {
                    $bridgeGroups[$info['bridgeID']][] = $ch;
                }
            }

            // Для каждого Local/EXT@internal-...;1 ищем собеседника в том же бридже
            foreach ($channelInfo as $ch => $info) {
                if (!preg_match('/^Local\/(\d+)@internal-[^;]+;1$/', $ch, $em)) continue;
                $ext      = $em[1];
                $bridgeId = $info['bridgeID'];
                if (!$bridgeId || !isset($bridgeGroups[$bridgeId])) continue;

                foreach ($bridgeGroups[$bridgeId] as $bridgeCh) {
                    $cid = $channelInfo[$bridgeCh]['callerID'] ?? null;
                    if ($cid && preg_match('/^\+?7\d{10}$/', $cid)) {
                        $memberCallerPhone[$ext] = $cid;
                        break;
                    }
                }
            }
        }

        foreach (explode("\n", $raw) as $line) {
            if (str_contains($line, 'Callers:'))  { $inCallers = true;  continue; }
            if (str_contains($line, 'Members:'))  { $inCallers = false; continue; }
            if (trim($line) === 'No Callers')     { continue; }

            if (!$inCallers && preg_match('/^\s+(\d+)\s+\(/', $line) && str_contains($line, 'has taken')) {
                preg_match('/^\s+(\d+)\s+/', $line, $m);
                $ext = $m[1];
                if (str_contains($line, '(in call)') || str_contains($line, '(Busy)')) {
                    $status = 'in_call';
                } elseif (str_contains($line, '(Ringing)')) {
                    $status = 'ringing';
                } elseif (str_contains($line, '(Unavailable)')) {
                    $status = 'unavailable';
                } else {
                    $status = 'idle';
                }
                $secs = null;
                if (preg_match('/last was (\d+) secs/', $line, $m)) {
                    $secs = (int) $m[1];
                }
                $members[] = compact('ext', 'status', 'secs');
            }

            if ($inCallers && preg_match('/^\s+(\d+)\.\s+(\S+)\s+\(wait:\s*([\d:]+)/', $line, $m)) {
                $phone = $channelPhones[$m[2]] ?? null;
                $callers[] = ['pos' => (int)$m[1], 'wait' => $m[3], 'phone' => $phone];
            }
        }

        // Собираем все номера для поиска адресов (очередь + операторы в разговоре)
        $allPhones = array_unique(array_filter(array_merge(
            array_column($callers, 'phone'),
            array_values($memberCallerPhone)
        )));

        $addressByPhone = [];
        $uidByPhone = [];
        $blockedByPhone = [];
        $sessionByPhone = [];
        foreach ($allPhones as $phone) {
            $digits = preg_replace('/\D/', '', $phone);
            if (strlen($digits) === 11 && $digits[0] === '8') $digits = '7' . substr($digits, 1);
            $suffix = substr($digits, -7);
            $call = Call::where('phone', 'like', "%{$suffix}")
                ->where(fn($q) => $q->whereNotNull('address_string')->orWhereNotNull('address_id')->orWhereNotNull('lanbilling_uid')->orWhereNotNull('lanbilling_blocked')->orWhereNotNull('session_online'))
                ->with('address')
                ->latest('called_at')
                ->first();
            if ($call) {
                // Если есть привязанный Address -- город+улица+дом оттуда (в
                // сыром address_string города никогда нет), квартиру берём
                // СВОЮ у звонка (Address.apartment общий на дом, может
                // относиться к другой заявке/типу услуги -- та же ловушка,
                // что была в address.full мобильного API).
                if ($call->address) {
                    $parts = array_filter([
                        $call->address->city,
                        $call->address->street,
                        $call->address->building,
                        $call->apartment ? 'кв. ' . $call->apartment : null,
                    ]);
                    $addressByPhone[$phone] = implode(', ', $parts);
                } else {
                    $addressByPhone[$phone] = $call->address_string;
                }
                $uidByPhone[$phone] = $call->lanbilling_uid;
                $blockedByPhone[$phone] = $call->lanbilling_blocked;
                $sessionByPhone[$phone] = ['online' => $call->session_online, 'ip' => $call->session_ip, 'redirect' => $call->session_redirect];
            }
        }

        $callers = array_map(fn($c) => array_merge($c, [
            'address' => $addressByPhone[$c['phone'] ?? ''] ?? null,
            'lanbilling_uid' => $uidByPhone[$c['phone'] ?? ''] ?? null,
            'lanbilling_blocked' => $blockedByPhone[$c['phone'] ?? ''] ?? null,
            'session_online'   => $sessionByPhone[$c['phone'] ?? '']['online'] ?? null,
            'session_ip'       => $sessionByPhone[$c['phone'] ?? '']['ip'] ?? null,
            'session_redirect' => $sessionByPhone[$c['phone'] ?? '']['redirect'] ?? null,
        ]), $callers);

        $members = array_map(function ($m) use ($memberCallerPhone, $addressByPhone, $uidByPhone, $blockedByPhone, $sessionByPhone) {
            if ($m['status'] !== 'in_call') return $m;
            $phone = $memberCallerPhone[$m['ext']] ?? null;
            return array_merge($m, [
                'caller_phone'   => $phone,
                'caller_address' => $phone ? ($addressByPhone[$phone] ?? null) : null,
                'caller_uid'     => $phone ? ($uidByPhone[$phone] ?? null) : null,
                'caller_blocked' => $phone ? ($blockedByPhone[$phone] ?? null) : null,
                'caller_session_online'   => $phone ? ($sessionByPhone[$phone]['online'] ?? null) : null,
                'caller_session_ip'       => $phone ? ($sessionByPhone[$phone]['ip'] ?? null) : null,
                'caller_session_redirect' => $phone ? ($sessionByPhone[$phone]['redirect'] ?? null) : null,
            ]);
        }, $members);

        return ['members' => $members, 'callers' => $callers];
    }

    public function dndStatus(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $exts = array_filter(explode(',', (string) $request->input('extensions', '')));
        if (empty($exts)) {
            return response()->json(['status' => 'skipped']);
        }

        // Для watchdog очереди -- не путать реальный "затык" с честным
        // DND, за которым решает сам оператор (не наша забота лечить).
        // ВАЖНО: раньше тут была узкая эвристика "missed_dnd за последние
        // 3 минуты" -- она пропускала стрики, начавшиеся раньше 3 минут
        // назад, но всё ещё не закрытые реальным ответом (как в бейдже).
        // Нашли на практике 2026-07-04: у 221 DND-стрик был старше 3 минут,
        // watchdog посчитал его "не в DND" и словил false positive. Теперь
        // используем ТУ ЖЕ логику стрика, что и в attachDndStatus() для
        // бейджа -- без ограничения по времени.
        $lastAnsweredByExt = Call::whereIn('operator_ext', $exts)
            ->where('queue_status', 'answered')
            ->select('operator_ext', \DB::raw('MAX(called_at) as last_answered_at'))
            ->groupBy('operator_ext')
            ->pluck('last_answered_at', 'operator_ext');

        // Тот же стрик закрывается не только ответом, но и фактом Ringing
        // (дозвон реально пошёл) или уходом в Unavailable (потеря регистрации,
        // не выбор оператора) -- см. attachDndCounts() для графика, та же
        // логика теперь и тут, чтобы watchdog не расходился с бейджем/графиком.
        $lastClosingByExt = DndLog::whereIn('extension', $exts)
            ->whereIn('state', ['ringing', 'unavailable'])
            ->select('extension', \DB::raw('MAX(created_at) as last_closed_at'))
            ->groupBy('extension')
            ->pluck('last_closed_at', 'extension');

        $allMissed = DndLog::whereIn('extension', $exts)
            ->where('state', 'missed_dnd')
            ->orderBy('created_at')
            ->get(['extension', 'created_at']);

        // PHP приводит числовые строковые ключи массива к int (groupBy
        // отдаёт $ext как int для "221" и т.п.) -- без явного (string)
        // json_encode отдаёт [221] БЕЗ кавычек, а watchdog (bash grep по
        // "[0-9]+") такое не парсит и молча получает пустой список.
        // Нашли на практике 2026-07-04: с момента этого коммита watchdog
        // ни разу не увидел честный DND, что дало ложный alert.
        $recent = collect();
        foreach ($allMissed->groupBy('extension') as $ext => $evList) {
            // pluck() отдаёт сырые строки (не Carbon), а не значения через
            // каст модели -- сравнивать строки datetime напрямую безопасно
            // (формат "Y-m-d H:i:s" сравнивается лексикографически верно).
            $lastAnswered = $lastAnsweredByExt->get($ext);
            $lastClosed   = $lastClosingByExt->get($ext);
            $lastClose    = $lastAnswered && $lastClosed
                ? max($lastAnswered, $lastClosed)
                : ($lastAnswered ?: $lastClosed);
            $inStreak = $evList->contains(fn($ev) => !$lastClose || (string) $ev->created_at > $lastClose);
            if ($inStreak) {
                $recent->push((string) $ext);
            }
        }
        $recent = $recent->unique()->values();

        return response()->json(['dnd_extensions' => $recent]);
    }

    public function alert(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $text = trim((string) $request->input('text', ''));
        if (!$text) {
            return response()->json(['status' => 'skipped']);
        }

        // Watchdog очереди АТС не может достучаться напрямую до
        // api.telegram.org (файрвол MikoPBX режет исходящий HTTPS кроме
        // vega8.ru) -- поэтому шлёт сюда, а HelpDesk уже ретранслирует
        // в Telegram (он и так умеет).
        (new TelegramService())->send('674796905', $text);
        (new MaxService())->send('161346780', $text);

        return response()->json(['status' => 'ok']);
    }

    public function ivrLog(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $action = $request->input('action', '');
        if (!$action) {
            return response()->json(['status' => 'skipped']);
        }

        IvrLog::create([
            'call_id'         => $request->input('call_id', ''),
            'phone'           => $request->input('phone', ''),
            'subscriber_name' => $request->input('name', null),
            'agreement_num'   => $request->input('agrmnum', null),
            'address'         => $request->input('address', null),
            'balance'         => is_numeric($request->input('balance')) ? (float) $request->input('balance') : null,
            // Код блокировки может отсутствовать (JSON null) -- это значит,
            // что аккаунт в LanBilling ещё не был найден на момент этого
            // действия (not_found/api_error/login-фейл до getVgroups), а НЕ
            // что счёт активен (код 0). Нельзя коэрсить в (int) с дефолтом 0 --
            // тогда "нет данных" неотличимо от настоящего "0 = активна".
            'blocked'         => is_numeric($request->input('blocked')) ? (int) $request->input('blocked') : null,
            'action'          => $action,
            'details'         => $request->input('details', null),
        ]);

        return response()->json(['status' => 'ok']);
    }

    public function dndLog(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $extension = $request->input('extension', '');
        $state     = $request->input('state', '');
        if (!$extension || !in_array($state, ['on', 'off', 'missed_dnd'], true)) {
            return response()->json(['status' => 'skipped']);
        }

        // missed_dnd может прилетать пачкой (несколько ожидающих в очереди
        // одновременно ловят DND у одного и того же добавочного) -- не пишем
        // журнал плотнее одной записи на 2 минуты на добавочный.
        if ($state === 'missed_dnd') {
            $recent = \App\Models\DndLog::where('extension', $extension)
                ->where('state', 'missed_dnd')
                ->where('created_at', '>=', now()->subMinutes(2))
                ->exists();
            if ($recent) {
                return response()->json(['status' => 'deduped']);
            }
        }

        \App\Models\DndLog::create([
            'extension'  => $extension,
            'state'      => $state,
            'created_at' => now(),
        ]);

        \App\Models\DndLog::where('created_at', '<', now()->subDays(5))->delete();

        return response()->json(['status' => 'ok']);
    }

    // Пуш записи разговора с МИКО (push-модель, см. память проекта: Хелпдеск -- публичный
    // хост, никогда не инициирует соединение в защищённую сеть сам; МИКО сама заливает
    // файл после завершения звонка). uniqueid = cdr_general.UNIQUEID -- идемпотентность
    // при повторе curl со стороны скрипта на МИКО.
    public function recording(Request $request): JsonResponse
    {
        if (!$this->hasValidIntegrationToken($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $request->validate([
            'file'       => 'required|file|mimetypes:audio/mpeg,audio/x-wav,audio/wav|max:51200',
            'uniqueid'   => 'required|string|max:64',
            'phone'      => 'required|string',
            'started_at' => 'required|date',
            'duration'   => 'nullable|integer',
            'disposition'=> 'nullable|string|max:20',
            'extension'  => 'nullable|string|max:20',
            'direction'  => 'nullable|in:incoming,outgoing',
        ]);

        if (\App\Models\Call::where('uniqueid', $request->uniqueid)->exists()) {
            return response()->json(['status' => 'deduped']);
        }

        $phone     = $this->normalizePhone($request->input('phone'));
        $startedAt = \Illuminate\Support\Carbon::parse($request->input('started_at'));

        $path = $request->file('file')->storeAs(
            'recordings/' . $startedAt->format('Y/m/d'),
            $request->input('uniqueid') . '.mp3',
            'local'
        );

        $data = [
            'uniqueid'       => $request->input('uniqueid'),
            'duration'       => $request->input('duration'),
            'disposition'    => $request->input('disposition'),
            'recording_path' => $path,
        ];
        if ($request->filled('direction')) {
            $data['direction'] = $request->input('direction');
        }

        // Сначала пытаемся найти уже залоггированный при начале звонка Call (lbphone.sh,
        // см. webhook() выше) и дополнить его -- это тот же звонок. Окно ±10 минут, потому что
        // CDR пишется после завершения звонка, а webhook() -- в начале. Если совпадения нет
        // (исходящий/внутренний звонок, либо webhook почему-то не сработал) -- заводим новую строку,
        // чтобы запись не пропала.
        // Сортировка по БЛИЗОСТИ к $startedAt, а не просто "последний по времени" --
        // при повторном звонке с того же номера в пределах 10 минут "desc" уводил
        // запись не на тот из двух звонков (обнаружено 2026-12-04 после разового
        // пакетного дозапуска бэклога, см. память project-recording-push-timezone-bug-20261204).
        $existing = $request->input('direction') === 'outgoing' ? null : \App\Models\Call::where('phone', $phone)
            ->whereNull('uniqueid')
            ->whereBetween('called_at', [$startedAt->copy()->subMinutes(10), $startedAt->copy()->addMinutes(10)])
            ->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, called_at, ?))', [$startedAt])
            ->first();

        if ($existing) {
            if ($request->filled('extension') && !$existing->operator_ext) {
                $data['operator_ext'] = $request->input('extension');
            }
            $existing->update($data);
        } else {
            $data['phone']        = $phone;
            $data['called_at']    = $startedAt;
            $data['event']        = 'recording';
            $data['operator_ext'] = $request->input('extension');
            \App\Models\Call::create($data);
        }

        return response()->json(['status' => 'ok']);
    }
}
