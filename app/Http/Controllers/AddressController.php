<?php

namespace App\Http\Controllers;

use App\Models\{Address, Territory};
use Illuminate\Support\Facades\DB;
use App\Services\AddressImportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AddressController extends Controller
{
    /**
     * Иерархический проводник адресов.
     * level 0 (нет параметров) — только фильтр, без списка
     * level 1 (?city=X)        — улицы города
     * level 2 (?city=X&street=Y) — дома на улице
     * level 3 (?city=X&street=Y&building=Z) — квартиры или ЧС
     */
    public function index(Request $request): Response
    {
        $city     = $request->get('city');
        $street   = $request->get('street');
        $building = $request->get('building');

        $cityList    = [];
        $streetList  = [];
        $buildingList= [];
        $aptList     = [];

        // Единая формула видимости по территориям (2026-08-04) — та же, что
        // в Заявках/Актах/быстром поиске адресов: territoryScopeIds() для
        // всех, кроме admin. Раньше эта иерархия (Города→Улицы→Дома→Квартиры)
        // вообще не скопилась — любой монтажник мог листать любой город/
        // улицу/дом в системе, не только свои.
        $user = auth()->user();
        $scopeToTerritory = !$user->isAdmin();
        $territoryIds     = $scopeToTerritory ? $user->territoryScopeIds() : collect();

        if (!$city) {
            // Уровень 0 — список городов
            $cityList = Address::selectRaw('city, COUNT(*) as count')
                ->whereNotNull('city')->where('city', '!=', '')
                ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $territoryIds))
                ->groupBy('city')->orderBy('city')
                ->get()
                ->map(fn($r) => ['name' => $r->city, 'count' => $r->count])
                ->toArray();

        } elseif (!$street) {
            // Уровень 1 — улицы города. Сортируем по названию БЕЗ префикса
            // (ул./пер./пр./бул. и т.п.) — иначе "ул. Х" и "Y" вперемешку
            // скачут по алфавиту вместо логичной сортировки по имени улицы,
            // по которому реально ищут (см. память проекта, normalizeStreet).
            $streetList = Address::selectRaw('street, COUNT(*) as count')
                ->where('city', $city)
                ->whereNotNull('street')
                ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $territoryIds))
                ->groupBy('street')
                ->get()
                ->map(fn($r) => ['name' => $r->street, 'count' => $r->count])
                ->sortBy(fn($r) => Address::normalizeStreet($r['name']))
                ->values()
                ->toArray();

        } elseif (!$building) {
            // Уровень 2 — дома на улице
            // Запрос 1: список домов с количеством адресных записей (единственный
            // запрос уровня, который нужно скопить по территории — запросы 2-4
            // ниже лишь досчитывают данные ПО УЖЕ отфильтрованному здесь списку
            // домов через pluck-lookup по имени дома, сами по себе видимость не
            // расширяют).
            $buildingsRaw = Address::selectRaw('building, COUNT(*) as cnt, MAX(id) as id')
                ->where('city', $city)->where('street', $street)->whereNotNull('building')
                ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $territoryIds))
                ->groupBy('building')
                ->orderByRaw('CAST(building AS UNSIGNED), building')
                ->get();

            // Запрос 2: количество квартир по домам из таблицы addresses
            $addrAptCounts = Address::selectRaw('building, COUNT(DISTINCT apartment) as apt_count')
                ->where('city', $city)->where('street', $street)
                ->whereNotNull('building')->whereNotNull('apartment')->where('apartment', '!=', '')
                ->groupBy('building')
                ->pluck('apt_count', 'building');

            // Запрос 3: количество квартир по домам из таблицы tickets
            $ticketAptCounts = \DB::table('tickets')
                ->join('addresses', 'tickets.address_id', '=', 'addresses.id')
                ->where('addresses.city', $city)->where('addresses.street', $street)
                ->whereNotNull('addresses.building')
                ->whereNotNull('tickets.apartment')->where('tickets.apartment', '!=', '')
                ->whereNull('tickets.deleted_at')
                ->selectRaw('addresses.building, COUNT(DISTINCT tickets.apartment) as apt_count')
                ->groupBy('addresses.building')
                ->pluck('apt_count', 'building');

            // Запрос 4: явное переопределение типа is_private (NULL = авто-определение)
            $privateOverrides = Address::selectRaw('building, MAX(is_private) as override')
                ->where('city', $city)->where('street', $street)
                ->whereNotNull('building')
                ->groupBy('building')
                ->pluck('override', 'building');

            $buildingList = $buildingsRaw->map(function ($r) use ($addrAptCounts, $ticketAptCounts, $privateOverrides) {
                $b             = $r->building;
                $aptsFromAddr  = (int)($addrAptCounts[$b]  ?? 0);
                $aptsFromTicks = (int)($ticketAptCounts[$b] ?? 0);
                $aptCount      = max($aptsFromAddr, $aptsFromTicks);
                $override      = $privateOverrides[$b] ?? null;

                if ($override !== null) {
                    // is_private=1 → ЧС; is_private=0 → МКД
                    $hasApts = !(bool)(int)$override;
                } else {
                    $hasApts = $aptsFromAddr > 0 || $aptsFromTicks > 0;
                }

                return [
                    'building'       => $b,
                    'count'          => $aptCount ?: $r->cnt,
                    'has_apartments' => $hasApts,
                    'id'             => $r->id,
                ];
            })->toArray();

        } else {
            // Уровень 3 — квартиры или данные дома
            $allInBuilding = Address::with('territory')
                ->where('city', $city)
                ->where('street', $street)
                ->where('building', $building)
                ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $territoryIds))
                ->orderByRaw('CAST(apartment AS UNSIGNED), apartment')
                ->get();

            $isMkdFromAddresses = $allInBuilding->filter(fn($a) => !empty($a->apartment))->isNotEmpty();

            // Проверяем явное переопределение типа
            $isPrivateOverride = $allInBuilding->filter(fn($a) => $a->is_private !== null)->first()?->is_private;

            $addressIds = $allInBuilding->pluck('id');
            $ticketApartments = \App\Models\Ticket::whereIn('address_id', $addressIds)
                ->whereNotNull('apartment')
                ->where('apartment', '!=', '')
                ->whereNull('deleted_at')
                ->orderByRaw('CAST(apartment AS UNSIGNED), apartment')
                ->distinct()
                ->pluck('apartment');

            // Звонки, смэтченные на этот дом -- группируем по СОБСТВЕННОЙ
            // квартире звонка (calls.apartment из разбора строки биллинга в
            // PbxController::matchAddress()), а не по address_id: матчинг не
            // различает квартиры внутри дома, все звонки на дом ссылаются на
            // одну и ту же запись Address, поэтому разбивка по квартирам
            // живёт только в calls.apartment -- та же логика, что уже у
            // ticketCountsByApt выше.
            $calls = \App\Models\Call::whereIn('address_id', $addressIds)
                ->whereNotNull('called_at')
                ->orderByDesc('called_at')
                ->get(['apartment', 'called_at', 'lanbilling_name', 'phone']);
            $callsByApt      = $calls->groupBy(fn($c) => $c->apartment ?? '');
            $callCountsByApt = $callsByApt->map->count();
            $lastCallByApt   = $callsByApt->map->first();

            if ($isPrivateOverride !== null) {
                $isMkd = !(bool)(int)$isPrivateOverride;
            } else {
                $isMkd = $isMkdFromAddresses || $ticketApartments->isNotEmpty();
            }

            // Единый запрос: количество заявок на квартиру (учитывает оба способа хранения).
            $rows = \DB::select(
                "SELECT COALESCE(NULLIF(t.apartment,''),NULLIF(a.apartment,''),'') AS apt_val, COUNT(*) AS cnt
                 FROM tickets t
                 JOIN addresses a ON t.address_id = a.id
                 WHERE a.city = ? AND a.street = ? AND a.building = ? AND t.deleted_at IS NULL
                 GROUP BY apt_val",
                [$city, $street, $building]
            );
            $ticketCountsByApt = collect($rows)->pluck('cnt', 'apt_val');

            if (!$isMkdFromAddresses && $ticketApartments->isNotEmpty()) {
                $baseAddress = $allInBuilding->first();
                $aptList = $ticketApartments->map(fn($apt) => array_merge(
                    $baseAddress ? $baseAddress->toArray() : [],
                    [
                        'apartment'        => $apt,
                        'id'               => $baseAddress?->id,
                        'tickets_count'    => (int)($ticketCountsByApt[$apt] ?? 0),
                        'calls_count'      => $callCountsByApt[$apt] ?? 0,
                        'last_call_at'     => $lastCallByApt->get($apt)?->called_at,
                        'last_caller_name' => $lastCallByApt->get($apt)?->lanbilling_name,
                    ]
                ))->toArray();
            } else {
                $aptList = $allInBuilding->map(fn($a) => array_merge(
                    $a->toArray(),
                    [
                        'tickets_count'    => (int)($ticketCountsByApt[$a->apartment ?? ''] ?? 0),
                        'calls_count'      => $callCountsByApt[$a->apartment ?? ''] ?? 0,
                        'last_call_at'     => $lastCallByApt->get($a->apartment ?? '')?->called_at,
                        'last_caller_name' => $lastCallByApt->get($a->apartment ?? '')?->lanbilling_name,
                    ]
                ))->toArray();
            }

            $buildingInfo = !$isMkd ? array_merge($allInBuilding->first()?->toArray() ?? [], [
                'calls_count'  => $calls->count(),
                'last_call_at' => $calls->first()?->called_at,
            ]) : null;
        }

        return Inertia::render('Addresses/Index', [
            'cityList'        => $cityList,
            'streetList'      => $streetList,
            'buildingList'    => $buildingList,
            'aptList'         => $aptList ?? [],
            'isMkd'           => $isMkd ?? null,
            'buildingInfo'    => $buildingInfo ?? null,
            'currentCity'     => $city,
            'currentStreet'   => $street,
            'currentBuilding' => $building,
            'territories'     => Territory::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Смена территории для ВСЕХ адресных записей дома разом (город+улица+дом)
     * — квартиры переезжают вместе с домом, а не по одной. Дом определяется
     * тем же триплетом (city, street, building), что и весь драм-даун в
     * index()/hierarchy() — нет отдельного "id дома", это виртуальная
     * группировка записей Address.
     */
    public function setBuildingTerritory(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'city'         => 'required|string',
            'street'       => 'required|string',
            'building'     => 'required|string',
            'territory_id' => 'required|exists:territories,id',
        ]);

        $count = Address::where('city', $data['city'])
            ->where('street', $data['street'])
            ->where('building', $data['building'])
            ->update(['territory_id' => $data['territory_id']]);

        return back()->with('success', "Территория обновлена: {$count} записей");
    }

    /**
     * Переименование улицы (город+название). Если исправленное название
     * совпадает с уже существующей улицей — это слияние: для каждого
     * адреса со старым названием ищем "двойника" на целевой улице по
     * (building, apartment); если двойник есть — переносим на него ссылки
     * заявок/звонков и удаляем старую запись (пробелы в данных двойника
     * донаполняем из удаляемой записи), иначе просто переписываем street.
     * Без совпадения — обычное переименование, все записи одной командой.
     * Сначала (без confirm_merge) только считаем и просим подтверждение —
     * это необратимая операция, слияние не должно происходить по опечатке.
     */
    /**
     * Общая логика переименования/слияния одного уровня иерархии адресов
     * (город / улица / дом). $scope -- фиксированные родительские поля,
     * $matchColumns -- дочерние колонки (кроме $column), по которым ищем
     * "двойника" на новом значении, чтобы слить вместо дублирования.
     */
    private function renameHierarchyLevel(string $column, array $scope, string $from, string $to, array $matchColumns): array
    {
        $moved  = 0;
        $merged = 0;

        // Пробелы донаполняем данными переносимой записи, только если у
        // двойника это поле пустое -- значения двойника имеют приоритет.
        $fillableGaps = ['subscriber_name', 'phone', 'contract_no', 'notes', 'lat', 'lng',
                          'is_private', 'entrance', 'floor'];
        $billingFields = ['lanbilling_id' => 'lanbilling_data', 'felix_id' => 'felix_data'];

        foreach (Address::where($scope)->where($column, $from)->lockForUpdate()->get() as $row) {
            $twinQuery = Address::where($scope)->where($column, $to)->where($column, '<>', $from);
            foreach ($matchColumns as $mc) {
                $twinQuery->when($row->$mc === null,
                    fn($q) => $q->whereNull($mc),
                    fn($q) => $q->where($mc, $row->$mc));
            }
            $twin = $twinQuery->lockForUpdate()->first();

            if ($twin) {
                $fill = [];
                foreach ($fillableGaps as $f) {
                    if (blank($twin->$f) && !blank($row->$f)) $fill[$f] = $row->$f;
                }
                foreach ($billingFields as $idField => $dataField) {
                    if (filled($row->$idField) && filled($twin->$idField) && $row->$idField !== $twin->$idField) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'address' => 'Слияние отменено: адреса связаны с разными записями одного биллинга.',
                        ]);
                    }

                    if (filled($row->$idField) && blank($twin->$idField)) {
                        $fill[$idField] = $row->$idField;
                        $fill[$dataField] = $row->$dataField;
                    } elseif (blank($twin->$dataField) && filled($row->$dataField)
                        && (blank($twin->$idField) || $row->$idField === $twin->$idField)) {
                        $fill[$dataField] = $row->$dataField;
                    }
                }

                \App\Models\Ticket::withTrashed()->where('address_id', $row->id)->update(['address_id' => $twin->id]);
                DB::table('calls')->where('address_id', $row->id)->update(['address_id' => $twin->id]);

                // Освобождаем уникальные внешние ID перед их переносом в целевую запись.
                $row->delete();
                if ($fill) $twin->update($fill);
                $merged++;
            } else {
                $row->update([$column => $to]);
                $moved++;
            }
        }

        return ['moved' => $moved, 'merged' => $merged];
    }

    public function renameStreet(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'city'          => 'required|string|max:100',
            'street'        => 'required|string|max:200',
            'new_street'    => 'required|string|max:200',
            'confirm_merge' => 'nullable|boolean',
        ]);

        $city = $data['city'];
        $from = $data['street'];
        $to   = trim($data['new_street']);

        if ($to === '') {
            return response()->json(['message' => 'Название улицы не может быть пустым'], 422);
        }
        if ($to === $from) {
            return response()->json(['ok' => true, 'moved' => 0, 'merged' => 0]);
        }

        $targetExists = Address::where('city', $city)->where('street', $to)->exists();

        if ($targetExists && !$request->boolean('confirm_merge')) {
            return response()->json([
                'needs_confirm' => true,
                'target_count'  => Address::where('city', $city)->where('street', $to)->count(),
                'source_count'  => Address::where('city', $city)->where('street', $from)->count(),
            ]);
        }

        $result = null;
        DB::transaction(function () use ($city, $from, $to, &$result) {
            $result = $this->renameHierarchyLevel('street', ['city' => $city], $from, $to, ['building', 'apartment']);
        });

        return response()->json(['ok' => true, 'moved' => $result['moved'], 'merged' => $result['merged']]);
    }

    public function renameCity(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'city'          => 'required|string|max:100',
            'new_city'      => 'required|string|max:100',
            'confirm_merge' => 'nullable|boolean',
        ]);

        $from = $data['city'];
        $to   = trim($data['new_city']);

        if ($to === '') {
            return response()->json(['message' => 'Название города не может быть пустым'], 422);
        }
        if ($to === $from) {
            return response()->json(['ok' => true, 'moved' => 0, 'merged' => 0]);
        }

        $targetExists = Address::where('city', $to)->exists();

        if ($targetExists && !$request->boolean('confirm_merge')) {
            return response()->json([
                'needs_confirm' => true,
                'target_count'  => Address::where('city', $to)->count(),
                'source_count'  => Address::where('city', $from)->count(),
            ]);
        }

        $result = null;
        DB::transaction(function () use ($from, $to, &$result) {
            $result = $this->renameHierarchyLevel('city', [], $from, $to, ['street', 'building', 'apartment']);
        });

        return response()->json(['ok' => true, 'moved' => $result['moved'], 'merged' => $result['merged']]);
    }

    public function renameBuilding(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'city'          => 'required|string|max:100',
            'street'        => 'required|string|max:200',
            'building'      => 'required|string|max:30',
            'new_building'  => 'required|string|max:30',
            'confirm_merge' => 'nullable|boolean',
        ]);

        $city   = $data['city'];
        $street = $data['street'];
        $from   = $data['building'];
        $to     = trim($data['new_building']);

        if ($to === '') {
            return response()->json(['message' => 'Номер/название дома не может быть пустым'], 422);
        }
        if ($to === $from) {
            return response()->json(['ok' => true, 'moved' => 0, 'merged' => 0]);
        }

        $scope = ['city' => $city, 'street' => $street];
        $targetExists = Address::where($scope)->where('building', $to)->exists();

        if ($targetExists && !$request->boolean('confirm_merge')) {
            return response()->json([
                'needs_confirm' => true,
                'target_count'  => Address::where($scope)->where('building', $to)->count(),
                'source_count'  => Address::where($scope)->where('building', $from)->count(),
            ]);
        }

        $result = null;
        DB::transaction(function () use ($scope, $from, $to, &$result) {
            $result = $this->renameHierarchyLevel('building', $scope, $from, $to, ['apartment']);
        });

        return response()->json(['ok' => true, 'moved' => $result['moved'], 'merged' => $result['merged']]);
    }

    public function bulkSetType(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'ids'   => 'required|array',
            'ids.*' => 'integer|exists:addresses,id',
            'type'  => 'required|in:private,mkd',
        ]);

        $reps = Address::whereIn('id', $data['ids'])
            ->get(['city', 'street', 'building'])
            ->unique(fn($a) => $a->city . '|' . $a->street . '|' . $a->building);

        DB::transaction(function () use ($reps, $data) {
            foreach ($reps as $rep) {
                if ($data['type'] === 'private') {
                    Address::where('city', $rep->city)
                        ->where('street', $rep->street)
                        ->where('building', $rep->building)
                        ->update(['is_private' => 1]);
                    // Удаляем записи с квартирами (тип МКД → ЧС)
                    Address::where('city', $rep->city)
                        ->where('street', $rep->street)
                        ->where('building', $rep->building)
                        ->whereNotNull('apartment')
                        ->where('apartment', '!=', '')
                        ->delete();
                } else {
                    Address::where('city', $rep->city)
                        ->where('street', $rep->street)
                        ->where('building', $rep->building)
                        ->update(['is_private' => 0]);
                }
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Неразрушительный флип ЧС→МКД: если создаётся запись с квартирой в доме,
     * у которого явно выставлен is_private=1 (ЧС), снимаем это переопределение
     * -- иначе новая квартира "потеряется" за отображением ЧС в index() (там
     * override форсирует ветку без квартир). NULL (авто-определение) и 0
     * (уже МКД) не трогаем. Удаления здесь нет -- оно применимо только в
     * обратную сторону, см. bulkSetType().
     */
    private function autoFlipToMkdIfNeeded(string $city, string $street, string $building): void
    {
        $override = Address::where('city', $city)->where('street', $street)->where('building', $building)
            ->whereNotNull('is_private')->value('is_private');

        if ($override !== null && (int) $override === 1) {
            Address::where('city', $city)->where('street', $street)->where('building', $building)
                ->update(['is_private' => 0]);
        }
    }

    /**
     * Плодение городов через опечатки/варианты написания типа (см. память
     * проекта: оператор выбрал тип "Город" + вписал "Макеевка" -> получил
     * отдельную строку "Город Макеевка" вместо существующей "Макеевка").
     * Непустой $city сверяется с уже существующими городами по
     * Address::normalizeCity(): при совпадении с другим написанием -- просим
     * подтвердить (как для улиц в store()), при полном отсутствии совпадений
     * (город реально новый) -- создание разрешено только id=1, остальным
     * нужно обратиться к администратору.
     */
    private function ensureCityAllowed(Request $request, string $city): ?\Illuminate\Http\RedirectResponse
    {
        $norm = Address::normalizeCity($city);

        $matched = Address::query()
            ->distinct()
            ->pluck('city')
            ->first(fn ($c) => Address::normalizeCity($c) === $norm);

        if ($matched !== null && $matched !== $city) {
            if (!$request->boolean('confirm_duplicate')) {
                return back()->withErrors([
                    'duplicate' => "Похоже, город «{$city}» -- это уже существующий «{$matched}». Если это разные города -- нажмите «Всё равно создать».",
                ])->withInput();
            }
            return null;
        }

        if ($matched === null && $request->user()?->id !== 1) {
            return back()->withErrors([
                'city_restricted' => "Города «{$city}» пока нет в системе. Добавить новый город может только администратор.",
            ])->withInput();
        }

        return null;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'city'            => 'required|string|max:100',
            'territory_id'    => 'required|exists:territories,id',
            'street'          => 'required|string|max:200',
            'building'        => 'nullable|string|max:30',
            'apartment'       => 'nullable|string|max:30',
            'entrance'        => 'nullable|string|max:10',
            'floor'           => 'nullable|string|max:10',
            'subscriber_name' => 'nullable|string|max:200',
            'phone'           => 'nullable|string|max:30',
            'contract_no'     => 'nullable|string|max:50',
            'apt_from'        => 'nullable|integer|min:1',
            'apt_to'          => 'nullable|integer|min:1',
            'building_from'   => 'nullable|integer|min:1',
            'building_to'     => 'nullable|integer|min:1',
            'building_step'   => 'nullable|integer|min:1',
            'confirm_duplicate' => 'nullable|boolean',
        ]);

        if ($cityError = $this->ensureCityAllowed($request, $data['city'])) {
            return $cityError;
        }

        $buildingFrom = $request->input('building_from');
        $buildingTo   = $request->input('building_to');
        $aptFrom      = $request->input('apt_from');
        $aptTo        = $request->input('apt_to');
        $buildStep    = max(1, (int) $request->input('building_step', 1));

        if ($buildingFrom && $buildingTo) {
            $created = 0;
            DB::transaction(function () use ($data, $buildingFrom, $buildingTo, $buildStep, $aptFrom, $aptTo, &$created) {
                for ($b = $buildingFrom; $b <= $buildingTo; $b += $buildStep) {
                    if ($aptFrom && $aptTo) {
                        $this->autoFlipToMkdIfNeeded($data['city'], $data['street'], (string) $b);
                        for ($apt = $aptFrom; $apt <= $aptTo; $apt++) {
                            Address::firstOrCreate(
                                ['city' => $data['city'], 'street' => $data['street'],
                                 'building' => (string)$b, 'apartment' => (string)$apt],
                                array_merge($data, ['building' => (string)$b, 'apartment' => (string)$apt])
                            );
                            $created++;
                        }
                    } else {
                        Address::firstOrCreate(
                            ['city' => $data['city'], 'street' => $data['street'],
                             'building' => (string)$b, 'apartment' => null],
                            array_merge($data, ['building' => (string)$b, 'apartment' => null])
                        );
                        $created++;
                    }
                }
            });
            return back()->with('success', "Создано {$created} записей");
        }

        // Компания образована слиянием ~10 провайдеров — один и тот же дом мог
        // уже попасть в addresses под другим написанием улицы (см. память проекта
        // и Address::normalizeStreet). Перед созданием одиночного адреса ищем
        // похожий в том же городе+доме+квартире и просим оператора подтвердить,
        // а не молча плодим дубли (или молча блокируем — вдруг это правда другой
        // дом с тем же номером на другой улице с похожим названием).
        if (!$request->boolean('confirm_duplicate')) {
            $streetNorm   = Address::normalizeStreet($data['street']);
            $buildingNorm = mb_strtolower(trim((string) ($data['building'] ?? '')));
            $aptNorm      = mb_strtolower(trim((string) ($data['apartment'] ?? '')));

            $dup = Address::where('city', $data['city'])
                ->where('building', trim((string) ($data['building'] ?? '')))
                ->get(['id', 'street', 'apartment', 'subscriber_name'])
                ->first(fn($a) => Address::normalizeStreet($a->street) === $streetNorm
                    && mb_strtolower(trim((string) $a->apartment)) === $aptNorm);

            if ($dup) {
                return back()->withErrors([
                    'duplicate' => "Похоже на дубль: уже есть адрес «{$dup->full_address}»"
                        . ($dup->subscriber_name ? " ({$dup->subscriber_name})" : '')
                        . ". Если это другой адрес — нажмите «Всё равно создать».",
                ])->withInput();
            }
        }

        DB::transaction(function () use ($data) {
            if (!blank($data['apartment'] ?? null)) {
                $this->autoFlipToMkdIfNeeded($data['city'], $data['street'], (string) ($data['building'] ?? ''));
            }
            Address::create($data);
        });
        return back()->with('success', 'Адрес добавлен');
    }

    public function update(Request $request, Address $address)
    {
        $data = $request->validate([
            'city'            => 'required|string|max:100',
            'territory_id'    => 'required|exists:territories,id',
            'street'          => 'required|string|max:200',
            'building'        => 'nullable|string|max:30',
            'apartment'       => 'nullable|string|max:30',
            'entrance'        => 'nullable|string|max:10',
            'subscriber_name' => 'nullable|string|max:200',
            'phone'           => 'nullable|string|max:30',
            'contract_no'     => 'nullable|string|max:50',
        ]);
        $address->update($data);
        return back()->with('success', 'Адрес обновлён');
    }

    public function destroy(Request $request, Address $address)
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Удаление адресов доступно только администратору.');
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");

        // FK tickets.address_id -- nullOnDelete(): без этой проверки заявки
        // на этот адрес молча остаются с address_id=NULL ("Адрес не указан"),
        // теряя территорию и ссылку на адрес, оставаясь на вид никак не
        // связанными с этим адресом при разборе, откуда они взялись.
        $ticketsCount = \App\Models\Ticket::where('address_id', $address->id)->count();
        if ($ticketsCount > 0) {
            return back()->with('error',
                "Нельзя удалить адрес: на него ссылается {$ticketsCount} " .
                ($ticketsCount === 1 ? 'заявка' : 'заявок') . ". Сначала перенесите или закройте эти заявки."
            );
        }

        // calls.address_id -- без FK-constraint (см. миграцию calls), та же
        // логика, что и для tickets: без проверки удаление молча оставляет
        // висячую ссылку в истории звонков.
        $callsCount = DB::table('calls')->where('address_id', $address->id)->count();
        if ($callsCount > 0) {
            return back()->with('error',
                "Нельзя удалить адрес: на него ссылается {$callsCount} " .
                ($callsCount === 1 ? 'звонок' : 'звонков') . " в истории вызовов."
            );
        }

        $address->delete();
        return back()->with('success', 'Адрес удалён');
    }

    // Удаление всех адресов на уровне город/улица/дом целиком -- массовое
    // необратимое удаление, по просьбе после случайного создания дубля
    // города с неверными адресами внутри. Доступно администраторам.
    private function ensureCanDeleteHierarchy(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Удаление адресов доступно только администратору.');
        abort_unless(app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()), 403, "Доступно только из доверенной сети -- ваш IP не в списке доверенных.");
    }

    public function destroyCity(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->ensureCanDeleteHierarchy($request);
        $data = $request->validate(['city' => 'required|string|max:100']);
        return $this->destroyHierarchyLevel('city', [], $data['city']);
    }

    public function destroyStreet(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->ensureCanDeleteHierarchy($request);
        $data = $request->validate([
            'city'   => 'required|string|max:100',
            'street' => 'required|string|max:200',
        ]);
        return $this->destroyHierarchyLevel('street', ['city' => $data['city']], $data['street']);
    }

    public function destroyBuilding(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->ensureCanDeleteHierarchy($request);
        $data = $request->validate([
            'city'     => 'required|string|max:100',
            'street'   => 'required|string|max:200',
            'building' => 'required|string|max:30',
        ]);
        return $this->destroyHierarchyLevel('building', ['city' => $data['city'], 'street' => $data['street']], $data['building']);
    }

    // Та же защита, что и в destroy(): блокируем, если есть ссылки из
    // заявок или истории звонков, чтобы не оставить висячих address_id.
    private function destroyHierarchyLevel(string $column, array $scope, string $value): \Illuminate\Http\JsonResponse
    {
        $ids = Address::where($scope)->where($column, $value)->pluck('id');

        if ($ids->isEmpty()) {
            return response()->json(['message' => 'Ничего не найдено'], 404);
        }

        $ticketsCount = \App\Models\Ticket::whereIn('address_id', $ids)->count();
        if ($ticketsCount > 0) {
            return response()->json(['message' =>
                "Нельзя удалить: на эти адреса ссылается {$ticketsCount} " .
                ($ticketsCount === 1 ? 'заявка' : 'заявок') . '. Сначала перенесите или закройте эти заявки.'
            ], 422);
        }

        $callsCount = DB::table('calls')->whereIn('address_id', $ids)->count();
        if ($callsCount > 0) {
            return response()->json(['message' =>
                "Нельзя удалить: на эти адреса ссылается {$callsCount} " .
                ($callsCount === 1 ? 'звонок' : 'звонков') . ' в истории вызовов.'
            ], 422);
        }

        $deleted = 0;
        DB::transaction(function () use ($ids, &$deleted) {
            $deleted = Address::whereIn('id', $ids)->delete();
        });

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    // territory_ids для фильтра по бригаде (опционально, через ?brigade_id=)
    // null = без ограничения (бригада не передана/не найдена/не покрывает территорий)
    private function brigadeTerritoryIds(Request $request): ?array
    {
        $brigadeId = $request->get('brigade_id');
        if (!$brigadeId) return null;
        $brigade = \App\Models\Brigade::find($brigadeId);
        if (!$brigade) return null;
        $ids = $brigade->territories()->pluck('territories.id')->all();
        return empty($ids) ? null : $ids;
    }

    public function hierarchy(Request $request): \Illuminate\Http\JsonResponse
    {
        $city     = $request->get('city');
        $street   = $request->get('street');
        $building = $request->get('building');
        $withId   = $request->boolean('with_id');
        $territoryIds = $this->brigadeTerritoryIds($request);

        if (!$city) {
            return response()->json(
                Address::selectRaw('DISTINCT city')
                    ->whereNotNull('city')->where('city', '!=', '')
                    ->when($territoryIds, fn($q) => $q->whereIn('territory_id', $territoryIds))
                    ->orderBy('city')->pluck('city')
            );
        }
        if (!$street) {
            // Сортируем по названию без префикса (ул./пер./пр./бул. и т.п.) —
            // иначе в выпадающем списке улицы вперемешку скачут по алфавиту
            // вместо сортировки по тому, по чему реально ищут (см. такой же
            // фикс в index() и Address::normalizeStreet).
            $streets = Address::selectRaw('DISTINCT street')
                ->where('city', $city)->whereNotNull('street')
                ->when($territoryIds, fn($q) => $q->whereIn('territory_id', $territoryIds))
                ->pluck('street');
            return response()->json(
                $streets->sortBy(fn($s) => Address::normalizeStreet($s))->values()
            );
        }
        if (!$building) {
            return response()->json(
                Address::selectRaw('DISTINCT building')
                    ->where('city', $city)->where('street', $street)
                    ->whereNotNull('building')
                    ->when($territoryIds, fn($q) => $q->whereIn('territory_id', $territoryIds))
                    ->orderByRaw('CAST(building AS UNSIGNED), building')->pluck('building')
            );
        }

        // Для редактирования адреса заявки нужна привязка к конкретной записи Address
        // (id), а не просто номер квартиры — берём строго из справочника, без
        // подмешивания ticket.apartment (в отличие от ветки ниже для Create.vue).
        if ($withId) {
            return response()->json(
                Address::where('city', $city)->where('street', $street)->where('building', $building)
                    ->whereNotNull('apartment')->where('apartment', '!=', '')
                    ->when($territoryIds, fn($q) => $q->whereIn('territory_id', $territoryIds))
                    ->orderByRaw('CAST(apartment AS UNSIGNED), apartment')
                    ->get(['id', 'apartment', 'subscriber_name'])
            );
        }

        $fromAddrs = Address::where('city', $city)->where('street', $street)->where('building', $building)
            ->whereNotNull('apartment')->where('apartment', '!=', '')
            ->distinct()->orderByRaw('CAST(apartment AS UNSIGNED), apartment')->pluck('apartment');
        $fromTickets = \App\Models\Ticket::whereHas('address', fn($q) =>
                $q->where('city', $city)->where('street', $street)->where('building', $building))
            ->whereNotNull('apartment')->where('apartment', '!=', '')
            ->whereNull('deleted_at')->distinct()
            ->orderByRaw('CAST(apartment AS UNSIGNED), apartment')->pluck('apartment');
        return response()->json($fromAddrs->merge($fromTickets)->unique()->values());
    }

    // Кириллица/латиница-омоглифы в номере дома ("23А" кириллица vs "23A"
    // латиница) визуально неотличимы, но это разные символы -- если оператор
    // печатает вручную (обычно кириллицей, т.к. раскладка русская), а адрес
    // в базе импортирован с латинской буквой (или наоборот), точное
    // сравнение building никогда не совпадёт, и адрес нельзя выбрать из
    // списка. Возвращаем обе версии буквы для поиска.
    private const HOMOGLYPHS = [
        'A' => 'А', 'А' => 'A', 'В' => 'B', 'B' => 'В', 'С' => 'C', 'C' => 'С',
        'Е' => 'E', 'E' => 'Е', 'Н' => 'H', 'H' => 'Н', 'К' => 'K', 'K' => 'К',
        'М' => 'M', 'M' => 'М', 'О' => 'O', 'O' => 'О', 'Р' => 'P', 'P' => 'Р',
        'Т' => 'T', 'T' => 'Т', 'Х' => 'X', 'X' => 'Х', 'У' => 'Y', 'Y' => 'У',
    ];

    private function buildingVariants(string $building): array
    {
        $variants = [$building];
        $lastChar = mb_substr($building, -1);
        $upper    = mb_strtoupper($lastChar);
        if (isset(self::HOMOGLYPHS[$upper])) {
            $alt = self::HOMOGLYPHS[$upper];
            if ($lastChar !== $upper) $alt = mb_strtolower($alt); // сохраняем регистр
            $variants[] = mb_substr($building, 0, -1) . $alt;
        }
        return array_unique($variants);
    }

    public function search(Request $request)
    {
        $q    = trim($request->get('q', ''));
        $user = auth()->user();

        // Единая формула видимости по территориям (2026-08-04) — та же, что
        // и в Заявках/Актах: territoryScopeIds() для всех, кроме admin.
        // Раньше здесь была своя формула "территории бригады, ЕСЛИ есть
        // бригада, ИНАЧЕ личные" (взаимоисключающе, не union) — теперь как
        // везде: объединение.
        //
        // Исключение -- создание/редактирование заявки (for_ticket=1):
        // оператор должен уметь завести заявку по адресу ЛЮБОГО города, не
        // только своей территории (звонок может быть откуда угодно, бригада
        // подбирается отдельно по территории самого адреса). Тот же экран
        // уже даёт неограниченный доступ через модалку "Выбор адреса"
        // (hierarchy() ниже вообще не скоупится по территории пользователя)
        // -- без этого исключения быстрый текстовый поиск и модалка на одной
        // и той же форме вели себя по-разному и молчком отфильтровывали
        // адреса из чужого города (баг: "чапаева 11" давал только Донецк,
        // хотя есть и в Донецке, и в Макеевке).
        $scopeToTerritory = !$user->isAdmin() && !$request->boolean('for_ticket');
        $userTerritories  = $scopeToTerritory ? $user->territoryScopeIds() : collect();

        // Точный резолв из модалки "Выбор адреса" -- city/street/building
        // там УЖЕ известны из иерархии (dropdown'ы), поэтому вместо
        // реконструкции текстовой строки и прогона через хрупкий разбор
        // ниже (ломался на нечисловых домах вроде "Гаражи" и на служебных
        // плейсхолдерах квартиры вроде "-", взятых из старых заявок) --
        // фильтруем БД напрямую по точным значениям.
        $exactCity      = trim((string) $request->get('city', ''));
        $exactStreet    = trim((string) $request->get('street', ''));
        $exactBuilding  = trim((string) $request->get('building', ''));
        $exactApartment = trim((string) $request->get('apartment', ''));

        $buildingHint  = null;
        $apartmentHint = null;

        if ($exactCity !== '' && $exactStreet !== '' && $exactBuilding !== '') {
            $buildingHint  = $exactBuilding;
            $apartmentHint = ($exactApartment !== '' && $exactApartment !== '-') ? $exactApartment : null;

            $addresses = Address::with('territory')
                ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $userTerritories))
                ->where('city', $exactCity)->where('street', $exactStreet)
                ->whereIn('building', $this->buildingVariants($exactBuilding))
                ->orderByRaw('CAST(building AS UNSIGNED)')
                ->limit(15)
                ->get(['id', 'city', 'street', 'building', 'apartment',
                       'subscriber_name', 'phone', 'contract_no', 'territory_id']);
        } else {
            $words     = array_values(array_filter(explode(' ', $q)));
            $textWords = $words;

            // Дом/квартира -- это ХВОСТОВЫЕ числовые токены, а не любое число в
            // строке. Улицы вида "20 партсъезда" начинают название с числа,
            // которое не имеет отношения к номеру дома -- раньше первое же
            // числовое слово (даже в начале, часть названия улицы) считалось
            // buildingHint, из-за чего запросы вроде "20 парт" или "20 партсъезда
            // 23A" не находили вообще ничего (дом "20" не существует, реальный
            // дом "23A" утекал в apartmentHint или вообще терялся).
            $tailNums = [];
            while (!empty($textWords) && count($tailNums) < 2 && preg_match('/^\d+(\/\d+)?[а-яёa-z]?$/iu', end($textWords))) {
                $tailNums[] = array_pop($textWords);
            }
            $tailNums = array_reverse($tailNums);
            if (count($tailNums) === 2) {
                [$buildingHint, $apartmentHint] = $tailNums;
            } elseif (count($tailNums) === 1) {
                $buildingHint = $tailNums[0];
            }

            $searchQuery = implode(' ', $textWords);

            if ($buildingHint) {
                // LIMIT должен ограничивать число РАЗНЫХ домов (city+street+
                // building), а не сырых строк -- иначе один большой МКД с
                // сотней именных квартир (у каждой квартиры своя запись
                // Address) съедает весь лимит(15) целиком, и другие
                // совпадения (в том числе тот же дом в ДРУГОМ городе) вообще
                // не попадают в выборку. Баг: "чапаева 11" находило только
                // Донецк (там огромный МКД на полторы сотни квартир), хотя
                // такой же дом есть и в Макеевке. Сначала находим до 15
                // РАЗНЫХ домов, затем по каждому берём одну представительную
                // запись -- сами квартиры дом-ветка ниже вытягивает отдельным
                // запросом, тут они не нужны.
                $buildingKeys = Address::query()
                    ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $userTerritories))
                    ->when($searchQuery, fn($q) => $q->search($searchQuery))
                    ->whereIn('building', $this->buildingVariants($buildingHint))
                    ->select('city', 'street', 'building')
                    ->distinct()
                    ->orderByRaw('CAST(building AS UNSIGNED)')
                    ->limit(15)
                    ->get();

                $addresses = collect();
                foreach ($buildingKeys as $key) {
                    $rep = Address::with('territory')
                        ->where('city', $key->city)->where('street', $key->street)->where('building', $key->building)
                        ->orderByRaw("(apartment IS NULL OR apartment = '') DESC")
                        ->first(['id', 'city', 'street', 'building', 'apartment',
                                 'subscriber_name', 'phone', 'contract_no', 'territory_id']);
                    if ($rep) $addresses->push($rep);
                }
            } else {
                $addresses = Address::with('territory')
                    ->when($scopeToTerritory, fn($q) => $q->whereIn('territory_id', $userTerritories))
                    ->when($searchQuery, fn($q) => $q->search($searchQuery))
                    ->orderByRaw('CAST(building AS UNSIGNED)')
                    ->limit(15)
                    ->get(['id', 'city', 'street', 'building', 'apartment',
                           'subscriber_name', 'phone', 'contract_no', 'territory_id']);
            }
        }

        $results     = [];
        $seenBuildings = [];

        foreach ($addresses as $a) {
            $baseLabel = collect([
                $a->city,
                $a->street,
                $a->building ? 'д.'.$a->building : null,
            ])->filter()->join(', ');

            if ($apartmentHint) {
                $bKey = $a->city . '|' . $a->street . '|' . $a->building;
                if (isset($seenBuildings[$bKey])) continue;
                $seenBuildings[$bKey] = true;

                // Раньше тут всегда брался $a -- ПЕРВЫЙ попавшийся адрес с
                // этим домом (при большом кол-ве квартир-строк это, по сути,
                // случайная запись, а НЕ реально запрошенная квартира), а
                // номер квартиры просто дописывался в label. В итоге
                // address_id указывал на чужую квартиру того же дома.
                // Теперь ищем реальную запись по квартире, если она есть.
                $exactApt = Address::where('city', $a->city)->where('street', $a->street)
                    ->where('building', $a->building)->where('apartment', $apartmentHint)
                    ->first(['id', 'subscriber_name', 'phone', 'contract_no']);
                $match = $exactApt ?? $a;

                $results[] = [
                    'id'              => $match->id,
                    'label'           => $baseLabel . ', кв.' . $apartmentHint,
                    'apartment'       => $apartmentHint,
                    'has_apartments'  => true,
                    'subscriber_name' => $match->subscriber_name,
                    'phone'           => $match->phone,
                    'contract_no'     => $match->contract_no,
                    'territory'       => $a->territory?->name,
                    'territory_id'    => $a->territory_id,
                    'building'        => $a->building,
                ];
            } elseif ($buildingHint) {
                $bKey = $a->city . '|' . $a->street . '|' . $a->building;
                if (isset($seenBuildings[$bKey])) continue;
                $seenBuildings[$bKey] = true;

                $ticketApts = \App\Models\Ticket::where('address_id', $a->id)
                    ->whereNotNull('apartment')->where('apartment', '!=', '')
                    ->distinct()->pluck('apartment');

                // Дом может быть смоделирован ОДНОЙ записью Address (без
                // квартир) или ОТДЕЛЬНОЙ записью на каждую квартиру -- во
                // втором случае у каждой квартиры СВОЙ address_id, и раньше
                // весь список квартир подставлял id ПЕРВОЙ попавшейся записи
                // ($a->id) на любую выбранную квартиру -- заявка привязывалась
                // к чужой квартире того же дома. Тянем реальные записи разом.
                $addrRows = Address::where('city', $a->city)->where('street', $a->street)
                    ->where('building', $a->building)->whereNotNull('apartment')->where('apartment', '!=', '')
                    ->get(['id', 'apartment', 'subscriber_name', 'phone', 'contract_no'])
                    ->keyBy('apartment');

                $allApts = $ticketApts->merge($addrRows->keys())->unique()
                    ->sortBy(fn($v) => (int) $v)->values();
                $hasApts = $allApts->isNotEmpty();

                if (!$hasApts) {
                    $results[] = [
                        'id'              => $a->id,
                        'label'           => $baseLabel,
                        'apartment'       => null,
                        'has_apartments'  => false,
                        'subscriber_name' => $a->subscriber_name,
                        'phone'           => $a->phone,
                        'contract_no'     => $a->contract_no,
                        'territory'       => $a->territory?->name,
                        'territory_id'    => $a->territory_id,
                    'building'        => $a->building,
                    ];
                }

                foreach ($allApts as $apt) {
                    $row = $addrRows->get($apt);
                    $results[] = [
                        'id'              => $row?->id ?? $a->id,
                        'label'           => $baseLabel . ', кв.' . $apt,
                        'apartment'       => $apt,
                        'has_apartments'  => true,
                        'subscriber_name' => $row?->subscriber_name ?? $a->subscriber_name,
                        'phone'           => $row?->phone ?? $a->phone,
                        'contract_no'     => $row?->contract_no ?? $a->contract_no,
                        'territory'       => $a->territory?->name,
                        'territory_id'    => $a->territory_id,
                    'building'        => $a->building,
                    ];
                }
            } else {
                $apt = $a->apartment;
                $results[] = [
                    'id'              => $a->id,
                    'label'           => $baseLabel . ($apt ? ', кв.'.$apt : ''),
                    'apartment'       => $apt,
                    'has_apartments'  => !empty($apt),
                    'subscriber_name' => $a->subscriber_name,
                    'phone'           => $a->phone,
                    'contract_no'     => $a->contract_no,
                    'territory'       => $a->territory?->name,
                    'territory_id'    => $a->territory_id,
                    'building'        => $a->building,
                ];
            }
        }

        // Раньше жёстко резалось до 15 результатов ВСЕГО -- для дома на 200
        // квартир это отрезало почти весь список (см. openAddrModal/take(12)
        // фикс выше). Ограничение по количеству ДОМОВ уже есть в исходном
        // запросе ($addresses->limit(15)), этого достаточно.
        return response()->json(array_values($results));
    }

    public function import(Request $request, AddressImportService $importer)
    {
        $this->authorize('manage-settings');
        $request->validate([
            'file' => [
                'required', 'file', 'max:10240',
                function ($attribute, $value, $fail) {
                    $ext = strtolower($value->getClientOriginalExtension());
                    if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
                        $fail('Файл должен быть в формате CSV, XLS или XLSX.');
                    }
                },
            ],
        ]);

        $result = $importer->import($request->file('file'), $request->user()?->id);
        return response()->json(['import_result' => $result]);
    }
    public function storeGeocode(Request $request, Address $address): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);
        $address->update(['lat' => $data['lat'], 'lng' => $data['lng']]);
        return response()->json(['ok' => true]);
    }

}