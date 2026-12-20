<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Act extends Model
{
    /**
     * Гейт Абонотдела на уровне модели (не только Policy/контроллера) — акт с
     * реальным типом (не legacy-бэкфилл, там type=null) нельзя перевести в
     * completed, пока не проведены все требуемые для этого типа стороны:
     * regular — ПЭО + Логистика, repair — только Логистика. См. память
     * project-acts-feature. Бэкфилл старых ticket_materials сознательно
     * оставляет type=null и обходит эту проверку — это исторические данные
     * до появления самого workflow.
     *
     * Сторона дополнительно не требуется, если у её роли сейчас нет права
     * на обработку актов (Настройки → Роли → acts.process_*) — тот же
     * принцип, что и в ActController::recomputeAfterProcessing()/
     * sideRequired(), продублирован здесь, потому что это НЕЗАВИСИМЫЙ гейт
     * на уровне модели (срабатывает при любом save(), не только через
     * контроллер). Живой кейс (2026-10-16): роль "Логистика" лишилась
     * acts.process_logistics — без этого исключения массовая архивация
     * сентябрьских актов упиралась бы в эту же проверку.
     */
    protected static function booted(): void
    {
        static::saving(function (Act $act) {
            // Акция разрешена на актах заявок на подключение всегда, и на
            // актах обычных заявок (Ticket) — только если тип заявки явно
            // помечен allows_promotion (Настройки → Типы заявок). См. память
            // project-acts-feature, "Акции по подключениям"/"Акции на
            // обычных заявках". Остальные типы заявок (ремонт и т.п.)
            // фиксированной ценой не оперируют. Плюс акт должен быть
            // regular — ремонтный акт (type=repair) по определению
            // бесплатный для абонента, акция там противоречива по смыслу.
            if ($act->promotion_id !== null) {
                $allowed = $act->type === 'regular' && (
                    $act->connection_request_id !== null
                    || ($act->ticket_id !== null && (bool) $act->ticket?->type?->allows_promotion)
                );

                if (!$allowed) {
                    throw new \RuntimeException(
                        'Акция недоступна для этого типа заявки.'
                    );
                }
            }

            if (!$act->isDirty('status') || $act->status !== 'completed' || $act->type === null) {
                return;
            }

            $logisticsDone = !static::sideRequired('logistics') || $act->logistics_processed_at !== null;
            $peoDone       = $act->type !== 'regular' || !static::sideRequired('peo') || $act->peo_processed_at !== null;
            $aoDone        = !static::sideRequired('subscriber_dept') || $act->subscriber_dept_processed_at !== null;

            if (!$logisticsDone || !$peoDone || !$aoDone) {
                throw new \RuntimeException(
                    "Акт {$act->number} нельзя завершить: не проведены все требуемые отделы (ПЭО/Логистика/Абонотдел)."
                );
            }
        });
    }

    /** Нужна ли виза этой стороны вообще — есть ли у её роли право её ставить. См. booted() выше. */
    private static function sideRequired(string $side): bool
    {
        static $cache = [];
        if (!array_key_exists($side, $cache)) {
            $role = Role::where('slug', $side)->first();
            $cache[$side] = $role ? $role->hasPermission("acts.process_{$side}") : true;
        }
        return $cache[$side];
    }

    protected $fillable = [
        'ticket_id', 'connection_request_id', 'number', 'type', 'status', 'created_by',
        'foreman_reviewed_by', 'foreman_reviewed_at', 'foreman_return_comment',
        'peo_processed_by', 'peo_processed_at',
        'logistics_processed_by', 'logistics_processed_at',
        'subscriber_dept_processed_by', 'subscriber_dept_processed_at',
        'subscriber_dept_completed_by', 'subscriber_dept_completed_at',
        'materials_changed_at', 'materials_corrected_at',
        'promotion_id', 'promotion_name', 'promotion_price',
        'free_for_subscriber', 'free_for_subscriber_by', 'free_for_subscriber_at',
        'cancelled_by', 'cancelled_at', 'cancel_comment',
    ];

    protected $casts = [
        'foreman_reviewed_at'          => 'datetime',
        'peo_processed_at'             => 'datetime',
        'logistics_processed_at'       => 'datetime',
        'subscriber_dept_processed_at' => 'datetime',
        'subscriber_dept_completed_at' => 'datetime',
        'materials_changed_at'         => 'datetime',
        'materials_corrected_at'       => 'datetime',
        'promotion_price'              => 'float',
        'free_for_subscriber'          => 'boolean',
        'free_for_subscriber_at'       => 'datetime',
        'cancelled_at'                 => 'datetime',
    ];

    public function ticket(): BelongsTo             { return $this->belongsTo(Ticket::class); }
    public function connectionRequest(): BelongsTo  { return $this->belongsTo(ConnectionRequest::class); }
    public function promotion(): BelongsTo          { return $this->belongsTo(Promotion::class); }
    public function materials(): HasMany  { return $this->hasMany(ActMaterial::class); }
    public function history(): HasMany    { return $this->hasMany(ActHistory::class)->latest(); }
    public function canceller(): BelongsTo { return $this->belongsTo(User::class, 'cancelled_by'); }
    public function freeForSubscriberSetter(): BelongsTo { return $this->belongsTo(User::class, 'free_for_subscriber_by'); }
    public function creator(): BelongsTo  { return $this->belongsTo(User::class, 'created_by'); }
    public function foremanReviewer(): BelongsTo         { return $this->belongsTo(User::class, 'foreman_reviewed_by'); }
    public function peoProcessor(): BelongsTo            { return $this->belongsTo(User::class, 'peo_processed_by'); }
    public function logisticsProcessor(): BelongsTo      { return $this->belongsTo(User::class, 'logistics_processed_by'); }
    public function subscriberDeptProcessor(): BelongsTo { return $this->belongsTo(User::class, 'subscriber_dept_processed_by'); }
    public function subscriberDeptCompleter(): BelongsTo { return $this->belongsTo(User::class, 'subscriber_dept_completed_by'); }

    // generateNumber(Ticket, type) убран (2026-09-12) — акт обычной заявки
    // больше не генерирует свой номер, а берёт готовый номер заявки
    // (см. Ticket::generateNumber() и TicketController::close()). Буква
    // типа акта (r/v — обычный/ремонт) из номера ушла вместе с этим —
    // тип остаётся обычным полем Act::type, просто не кодируется в строке.

    /**
     * Номер акта для заявки на подключение: <in|cn>-YYMMDDNNN — буквенный префикс
     * определяется участком (ServiceType), который теперь выбирается один раз при
     * создании заявки на подключение (connection_requests.service_type_id), а не
     * заново при закрытии. Тип самого акта (Act.type) при этом всегда 'regular' —
     * см. память project-acts-feature, "Заявки на подключение" — регулярный/
     * ремонтный акт как ось не относится к новым подключениям, только к участку
     * в номере.
     *
     * С 2026-11-03 это уже не единственный источник номера -- при закрытии акт
     * почти всегда просто копирует готовый ConnectionRequest::number (см.
     * ConnectionRequest::assignNumber(), присваивается при назначении даты).
     * Этот метод остаётся как генератор самой схемы номера (prefix+
     * nextNumberForPrefix) и как резервный путь для заявок, у которых по
     * какой-то причине своего номера ещё нет (см. контроллеры close()/addAct()).
     */
    public static function generateNumberForConnectionRequest(ConnectionRequest $connectionRequest): string
    {
        $lower = mb_strtolower((string) $connectionRequest->serviceType?->name);
        $prefix = (str_contains($lower, 'ктв') || str_contains($lower, 'ctv') || str_contains($lower, 'кабел'))
            ? 'cn' : 'in';

        return static::nextNumberForPrefix($prefix);
    }

    /**
     * Цифровая часть номера (3 знака, 000-999, с 2026-11-27 -- см.
     * Ticket::generateNumber(), тот же повод: 99 в день мало) -- дата создания акта +
     * порядковый номер СЕГОДНЯ в рамках именно этого буквенного префикса
     * (свой отдельный счётчик с 01 на каждый префикс каждый день; префиксы
     * друг другу не мешают). Буквенная часть перед дефисом не менялась.
     *
     * Существующие акты со старой сквозной схемой (<префикс>-NNNNNN, без даты)
     * сознательно не переименовываются и не мешают новой генерации — LIKE-поиск
     * ищет строго по сегодняшней дате в качестве части префикса, старые шести-
     * значные номера под него не подпадают.
     */
    /**
     * lockForUpdate() — намеренно: без него это обычный consistent-read SELECT,
     * который в MySQL REPEATABLE READ (дефолт) не видит чужие коммиты, случившиеся
     * после старта нашей транзакции — включая коммит конкурента, случившийся между
     * НАШИМ чтением и его записью. Два монтажника, закрывающих заявки с одним
     * префиксом (например "ir") почти одновременно, иначе оба посчитают один и тот
     * же следующий номер. FOR UPDATE — locking read, всегда читает актуальные
     * закоммиченные данные и ставит блокировку: второй запрос физически подождёт
     * коммита первого и увидит уже его номер. См. createWithGeneratedNumber() —
     * связка "блокировка + retry на дубликат" целиком закрывает и обычный случай
     * (есть что блокировать), и редкий (первый акт дня с этим префиксом — блокировать
     * ещё нечего, тогда сработает retry на ошибке уникальности number).
     *
     * С 2026-11-03 префиксы in-/cn- общие на ДВА столбца: acts.number и
     * connection_requests.number — номер заявке на подключение присваивается
     * раньше, при назначении даты (см. ConnectionRequest::assignNumber()), и
     * только позже копируется в сам Act при закрытии. Пока акта ещё нет,
     * "забронированный" номер существует только в connection_requests —
     * поэтому кандидат ищется по максимуму и проверке занятости в обеих
     * таблицах, иначе два параллельных процесса (назначение даты одной
     * заявке и закрытие другой) могли бы выбрать один и тот же номер.
     */
    private static function nextNumberForPrefix(string $prefix): string
    {
        $searchPrefix = $prefix . '-' . now()->format('ymd');
        $searchLen    = mb_strlen($searchPrefix);
        $numericExpr  = 'CAST(SUBSTRING(number, ' . ($searchLen + 1) . ') AS UNSIGNED)';

        $lastNumber = static::where('number', 'LIKE', $searchPrefix . '%')
            ->orderByRaw($numericExpr . ' DESC')
            ->lockForUpdate()
            ->value('number');
        $lastNum = $lastNumber ? (int) mb_substr($lastNumber, $searchLen) : 0;

        $lastFromRequests = ConnectionRequest::withTrashed()->where('number', 'LIKE', $searchPrefix . '%')
            ->orderByRaw($numericExpr . ' DESC')
            ->lockForUpdate()
            ->value('number');
        $lastNumFromRequests = $lastFromRequests ? (int) mb_substr($lastFromRequests, $searchLen) : 0;

        $candidate = max($lastNum, $lastNumFromRequests) + 1;
        while (
            static::where('number', $searchPrefix . str_pad($candidate, 3, '0', STR_PAD_LEFT))->exists()
            || ConnectionRequest::withTrashed()->where('number', $searchPrefix . str_pad($candidate, 3, '0', STR_PAD_LEFT))->exists()
        ) {
            $candidate++;
        }

        return $searchPrefix . str_pad($candidate, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Создать акт с автогенерированным номером устойчиво к гонке параллельных
     * закрытий (см. nextNumberForPrefix() — там блокировка на обычный случай,
     * здесь — retry-подстраховка на редкий случай "первый акт дня с этим
     * префиксом", когда блокировать ещё нечего). $numberResolver вызывается
     * заново на каждой попытке — при повторном вызове видит уже закоммиченный
     * номер конкурента (за счёт lockForUpdate) и посчитает следующий свободный.
     */
    public static function createWithGeneratedNumber(array $data, \Closure $numberResolver, int $maxAttempts = 5): self
    {
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                return static::create($data + ['number' => $numberResolver()]);
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() !== '23000' || $attempt === $maxAttempts) {
                    throw $e;
                }
                // Коллизия по уникальному number — конкурент забронировал этот номер
                // первым между нашим чтением и записью. Пробуем следующий кандидат.
            }
        }
    }
}
