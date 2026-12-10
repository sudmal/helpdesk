<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Приём справочника адресов от ЛанБиллинга и Felix КТВ -- вызывается
 * СКРИПТОМ НА СТОРОНЕ БИЛЛИНГА (не Хелпдеском). HelpDesk -- публичный хост в
 * интернете, принципиально не имеет доступа внутрь защищённой сети биллингов,
 * поэтому направление строго одно: биллинг сам пушит сюда, Хелпдеск никогда
 * не обращается к биллингу (тот же принцип, что у PbxController::recording()
 * и ConnectionRequestController::storeFromWebsite()). См. память проекта
 * project-billing-address-sync-plan-20261204.
 */
class AddressSyncController extends Controller
{
    public function sync(Request $request): JsonResponse
    {
        // Переиспользуем уже существующий редактируемый белый список IP
        // (Настройки -> Безопасность, SystemSetting 'login_ip_whitelist',
        // см. LoginThrottleService) -- он по умолчанию уже включает
        // 193.233.140.0/22, то есть и ЛанБиллинг (.18), и Felix КТВ (.38).
        // Отдельный allowlist в .env не нужен -- один список, одно место
        // редактирования в UI.
        if (!app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip())) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $token = $request->bearerToken() ?? $request->input('token');
        if (!$token || $token !== config('services.billing_sync.token')) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'source'              => 'required|in:lanbilling,felix_ktv',
            'addresses'           => 'required|array|max:1000',
            'addresses.*.external_id'     => 'required|string|max:64',
            'addresses.*.city'            => 'nullable|string|max:255',
            'addresses.*.street'          => 'nullable|string|max:255',
            'addresses.*.building'        => 'nullable|string|max:255',
            'addresses.*.apartment'       => 'nullable|string|max:255',
            'addresses.*.entrance'        => 'nullable|string|max:255',
            'addresses.*.floor'           => 'nullable|string|max:255',
            'addresses.*.subscriber_name' => 'nullable|string|max:255',
            'addresses.*.phone'           => 'nullable|string|max:255',
            'addresses.*.contract_no'     => 'nullable|string|max:255',
            'addresses.*.is_private'      => 'nullable|boolean',
            'addresses.*.raw'             => 'nullable|array',
        ]);

        $source  = $data['source'];
        $idField   = $source === 'lanbilling' ? 'lanbilling_id'   : 'felix_id';
        $dataField = $source === 'lanbilling' ? 'lanbilling_data' : 'felix_data';

        // Кэш городов по нормализованному имени -- чтобы не плодить варианты
        // написания (см. Address::normalizeCity, та же логика, что в
        // AddressImportService). В отличие от ручного импорта CSV, здесь это
        // авторитетный структурированный справочник биллинга, а не вольный
        // текст оператора -- поэтому новые города создаём автоматически (не
        // требуем подтверждения администратора), но перечисляем их в ответе,
        // чтобы было видно, что появилось.
        $existingCities = Address::query()->distinct()->pluck('city')
            ->filter()
            ->mapWithKeys(fn($c) => [Address::normalizeCity($c) => $c])
            ->toArray();

        // Аналогично для улиц -- биллинг иногда присылает составное "улица
        // NN/описание" (ларёк/гараж) в поле street вместо отдельного дома
        // (см. Address::splitEmbeddedBuilding). Берём только хорошо
        // представленные улицы (>=30 записей) как эталон, чтобы не сверяться
        // со случайным одиночным мусором.
        $existingStreets = [];
        foreach (Address::query()
            ->select('city', 'street', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('street')->where('street', '!=', '')
            ->groupBy('city', 'street')->get() as $row) {
            if ($row->cnt < 30) continue;
            $norm = Address::normalizeStreet($row->street);
            if ($norm === '') continue;
            if (!isset($existingStreets[$row->city][$norm]) || $existingStreets[$row->city][$norm]['cnt'] < $row->cnt) {
                $existingStreets[$row->city][$norm] = ['street' => $row->street, 'cnt' => $row->cnt];
            }
        }

        // Карта город+улица -> преобладающая территория -- биллинг не знает
        // про территории ХелпДеска вообще, поэтому у новых/досинхронизированных
        // адресов territory_id иначе так и остаётся NULL навсегда (адрес
        // "невидим" для операторов, у которых доступ скопирован по
        // территориям -- заявки по такому адресу не попадают им в
        // календарь/список, см. разбор обрыва на ул. Минская 27, 2026-12-08).
        // Берём самую частую территорию для этой улицы как разумный дефолт;
        // ручная правка через "Сменить территорию дома" всегда может
        // переопределить -- здесь только подстраховка для новых записей.
        $existingTerritories = [];
        foreach (Address::query()
            ->select('city', 'street', 'territory_id', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('territory_id')
            ->groupBy('city', 'street', 'territory_id')->get() as $row) {
            $norm = Address::normalizeStreet($row->street);
            if ($norm === '') continue;
            if (!isset($existingTerritories[$row->city][$norm]) || $existingTerritories[$row->city][$norm]['cnt'] < $row->cnt) {
                $existingTerritories[$row->city][$norm] = ['territory_id' => $row->territory_id, 'cnt' => $row->cnt];
            }
        }

        $created  = 0;
        $updated  = 0;
        $skipped  = 0;
        $newCities = [];
        $errors   = [];

        DB::transaction(function () use (
            $data, $source, $idField, $dataField, &$existingCities, $existingStreets, $existingTerritories,
            &$created, &$updated, &$skipped, &$newCities, &$errors
        ) {
            foreach ($data['addresses'] as $index => $row) {
                try {
                    $externalId = trim($row['external_id']);
                    $city       = trim((string) ($row['city'] ?? ''));
                    $street     = trim((string) ($row['street'] ?? ''));
                    $building   = trim((string) ($row['building'] ?? ''));
                    $apartmentRaw = $row['apartment'] ?? null;
                    $apartment  = $apartmentRaw !== null && $apartmentRaw !== ''
                        ? trim((string) $apartmentRaw) : null;

                    if ($city === '' || $street === '' || $building === '') {
                        $skipped++;
                        $errors[] = "external_id={$externalId}: не заполнены город/улица/дом";
                        continue;
                    }

                    $resolvedCity = Address::resolveCityName($city, $existingCities);
                    if ($resolvedCity !== null) {
                        $city = $resolvedCity;
                    } else {
                        $existingCities[Address::normalizeCity($city)] = $city;
                        $newCities[$city] = true;
                    }

                    $streetSplit = Address::splitEmbeddedBuilding($street, $existingStreets[$city] ?? []);
                    if ($streetSplit !== null) {
                        [$splitStreet, $splitBuilding, $splitExtra] = $streetSplit;
                        $parts = array_values(array_unique(array_filter(
                            array_map('trim', [$splitExtra, $building, $apartment]),
                            fn($v) => $v !== null && $v !== ''
                        )));
                        $street    = $splitStreet;
                        $building  = $splitBuilding;
                        $apartment = $parts ? implode(' ', $parts) : null;
                    }

                    $building = Address::resolveBuildingName($city, $street, $building);

                    $fillable = array_filter([
                        'subscriber_name' => trim((string) ($row['subscriber_name'] ?? '')) ?: null,
                        'phone'           => trim((string) ($row['phone'] ?? '')) ?: null,
                        'contract_no'     => trim((string) ($row['contract_no'] ?? '')) ?: null,
                        'entrance'        => trim((string) ($row['entrance'] ?? '')) ?: null,
                        'floor'           => trim((string) ($row['floor'] ?? '')) ?: null,
                    ], fn($v) => $v !== null);

                    // 1) быстрый путь: уже привязан к этому external_id предыдущей синхронизацией
                    $address = Address::where($idField, $externalId)->first();

                    // 2) первая встреча этого external_id -- ищем совпадение по самому
                    // адресу (вдруг уже есть, введён вручную или из другого источника),
                    // чтобы не завести дубль-строку (тот же принцип, что в
                    // AddressController::store()/AddressImportService).
                    if (!$address) {
                        $streetNorm = Address::normalizeStreet($street);
                        $aptNorm    = mb_strtolower(trim((string) $apartment));
                        $matches = Address::where('city', $city)
                            ->where('building', $building)
                            ->get(['id', 'street', 'apartment'])
                            ->filter(fn($a) => Address::normalizeStreet($a->street) === $streetNorm
                                && mb_strtolower(trim((string) $a->apartment)) === $aptNorm);
                        if ($matches->count() > 1) {
                            $skipped++;
                            $errors[] = "external_id={$externalId}: найдено несколько совпадающих адресов";
                            continue;
                        }

                        if ($match = $matches->first()) {
                            $address = Address::whereKey($match->id)->lockForUpdate()->first();
                            if ($address && filled($address->$idField) && $address->$idField !== $externalId) {
                                $skipped++;
                                $errors[] = "external_id={$externalId}: адрес уже связан с другой записью этого биллинга";
                                continue;
                            }
                        }
                    }

                    $territoryId = null;
                    if (!$address || blank($address->territory_id)) {
                        $streetNorm = Address::normalizeStreet($street);
                        $buildingTerritories = Address::where('city', $city)
                            ->where('building', $building)
                            ->whereNotNull('territory_id')
                            ->get(['street', 'territory_id'])
                            ->filter(fn($candidate) => Address::normalizeStreet($candidate->street) === $streetNorm)
                            ->pluck('territory_id')
                            ->unique();

                        // У дома может быть другая территория, чем у большинства адресов улицы.
                        $territoryId = $buildingTerritories->count() === 1
                            ? $buildingTerritories->first()
                            : ($existingTerritories[$city][$streetNorm]['territory_id'] ?? null);
                    }

                    if ($address) {
                        $changed = false;
                        foreach ($fillable as $field => $value) {
                            if (blank($address->$field)) {
                                $address->$field = $value;
                                $changed = true;
                            }
                        }
                        if (blank($address->territory_id) && $territoryId !== null) {
                            $address->territory_id = $territoryId;
                            $changed = true;
                        }
                        if ($address->$idField !== $externalId) {
                            $address->$idField = $externalId;
                            $changed = true;
                        }
                        $address->$dataField = $row['raw'] ?? $row;
                        $address->save();
                        if ($changed) {
                            $updated++;
                        }
                        continue;
                    }

                    $newData = array_merge($fillable, [
                        'city'        => $city,
                        'street'      => $street,
                        'building'    => $building,
                        'apartment'   => $apartment,
                        'territory_id' => $territoryId,
                        $idField      => $externalId,
                        $dataField    => $row['raw'] ?? $row,
                    ]);
                    if (array_key_exists('is_private', $row) && $row['is_private'] !== null) {
                        $newData['is_private'] = (bool) $row['is_private'];
                    }

                    Address::create($newData);
                    $created++;
                } catch (\Exception $e) {
                    $skipped++;
                    $errors[] = "external_id=" . ($row['external_id'] ?? '?') . ": " . $e->getMessage();
                }
            }
        });

        return response()->json([
            'status'     => 'ok',
            'created'    => $created,
            'updated'    => $updated,
            'skipped'    => $skipped,
            'new_cities' => array_keys($newCities),
            'errors'     => $errors,
        ]);
    }
}
