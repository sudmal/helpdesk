<?php

namespace App\Console\Commands;

use App\Models\Address;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Для адресов без territory_id, у которых на той же улице/городе вообще
 * нет ни одного уже размеченного адреса (новая улица/микрорайон -- см.
 * AddressSyncController, где territory_id подставляется по большинству
 * для known улиц) -- геокодируем представителя улицы через Nominatim и
 * берём территорию ближайшего уже геокодированного+размеченного адреса.
 * Полностью автономно (без ручной разметки); при пересечении зон
 * (территории Макеевки географически местами накладываются) заведомо
 * берём ближайшего соседа, не пытаясь определить "уверенность" -- так
 * решил владелец бизнеса 2026-12-08.
 */
class BackfillAddressTerritories extends Command
{
    protected $signature = 'addresses:backfill-territories {--limit=300}';

    protected $description = 'Автоназначение territory_id новым улицам без эталона (геокодирование + ближайший сосед)';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');

        $reference = Address::whereNotNull('lat')->whereNotNull('territory_id')
            ->get(['lat', 'lng', 'territory_id'])
            ->map(fn($a) => ['lat' => (float) $a->lat, 'lng' => (float) $a->lng, 'territory_id' => $a->territory_id])
            ->values()->all();

        if (empty($reference)) {
            $this->warn('Нет геокодированных адресов с территорией -- эталонов нет, пропуск.');
            return 0;
        }

        $groups = Address::whereNull('territory_id')
            ->selectRaw('city, street, COUNT(*) as cnt, MIN(id) as sample_id')
            ->groupBy('city', 'street')
            ->orderByDesc('cnt')
            ->limit($limit)
            ->get();

        $assigned = 0;
        $failed   = 0;

        foreach ($groups as $group) {
            $sample = Address::find($group->sample_id);
            if (!$sample) continue;

            if (!$sample->lat) {
                $coords = $this->geocode($sample->city, $sample->street);
                sleep(1);
                if ($coords === null) {
                    $failed++;
                    $this->warn("  геокодирование не удалось: {$group->city}, {$group->street}");
                    continue;
                }
                $sample->updateQuietly(['lat' => $coords[0], 'lng' => $coords[1]]);
            }

            $nearestTerritory = null;
            $nearestDist = null;
            foreach ($reference as $ref) {
                $d = $this->haversine((float) $sample->lat, (float) $sample->lng, $ref['lat'], $ref['lng']);
                if ($nearestDist === null || $d < $nearestDist) {
                    $nearestDist = $d;
                    $nearestTerritory = $ref['territory_id'];
                }
            }

            if ($nearestTerritory === null) {
                $failed++;
                continue;
            }

            Address::where('city', $group->city)->where('street', $group->street)
                ->whereNull('territory_id')
                ->update(['territory_id' => $nearestTerritory]);

            // Добавляем только что размеченную точку в эталоны -- чтобы
            // следующие группы в этом же запуске тоже могли на неё сослаться.
            $reference[] = ['lat' => (float) $sample->lat, 'lng' => (float) $sample->lng, 'territory_id' => $nearestTerritory];

            $assigned += $group->cnt;
            $this->line(sprintf('  %s, %s -> territory %d (%.1f км, %d адресов)', $group->city, $group->street, $nearestTerritory, $nearestDist, $group->cnt));
        }

        $this->info("Готово: назначено адресов={$assigned}, не удалось={$failed}");
        return 0;
    }

    /**
     * В отличие от GeocodeAddresses::geocodeOne (который шлёт в Nominatim
     * "город, улица, дом" как есть) здесь сперва пробуем БЕЗ приставок
     * (ул./п./мкр./б-р и т.п.) -- для неформальных топонимов (посёлков,
     * микрорайонов) это резко повышает шанс найти совпадение в OSM, который
     * чаще знает "Котовского", чем "п Котовского". Если не нашли -- пробуем
     * как есть, запасным путём. Нарочно НЕ переиспользуем
     * Address::normalizeStreet() -- тот список приставок заточен под
     * сравнение дублей (другая задача), здесь свой, шире (добавлены
     * "мкр"/"п" без точки), чтобы не трогать уже проверенную логику дедупа.
     */
    private function geocode(string $city, string $street): ?array
    {
        $centerLat = 48.0835;
        $centerLng = 37.9742;
        $maxRadius = 100.0;

        $prefixes = ['ул\.?', 'улица', 'пр-?кт', 'пр-т', 'пр\.?', 'проспект',
            'пер\.?', 'переулок', 'бул\.?', 'блв\.?', 'б-р', 'бульвар',
            'мкрн?\.?', 'микрорайон', 'кв-л', 'квартал',
            'пос\.?', 'поселок', 'посёлок', 'п\.?', 'с\.?', 'село', 'х\.?', 'хутор'];
        $normalized = preg_replace(
            '/^(' . implode('|', $prefixes) . ')\s+/iu',
            '',
            trim($street)
        );

        foreach (array_unique(array_filter([$normalized, $street])) as $q) {
            try {
                $res = Http::timeout(5)
                    ->withHeaders(['User-Agent' => 'HelpDesk-Geocoder/1.0'])
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'q'            => "{$city}, {$q}",
                        'format'       => 'json',
                        'limit'        => 1,
                        'countrycodes' => 'ua,ru',
                        'viewbox'      => '36.5,49.0,39.5,47.0',
                        'bounded'      => 1,
                    ]);
                $data = $res->json();
                if (empty($data[0]['lat'])) continue;

                $lat = round((float) $data[0]['lat'], 6);
                $lng = round((float) $data[0]['lon'], 6);
                if ($this->haversine($lat, $lng, $centerLat, $centerLng) > $maxRadius) continue;

                return [$lat, $lng];
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
