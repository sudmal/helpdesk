<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Address extends Model
{
    protected $appends = ['full_address'];

    protected $fillable = [
        'territory_id', 'city', 'street', 'building', 'apartment',
        'entrance', 'floor', 'subscriber_name', 'phone', 'contract_no',
        'lanbilling_id', 'lanbilling_data', 'felix_id', 'felix_data',
        'notes', 'lat', 'lng', 'is_private',
    ];

    protected $casts = ['lanbilling_data' => 'array', 'felix_data' => 'array'];

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->latest();
    }

    public function calls(): HasMany
    {
        return $this->hasMany(Call::class)->latest('called_at');
    }

    /** Человекочитаемый адрес */
    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->city,
            $this->street,
            $this->building,
            $this->apartment ? 'кв. ' . $this->apartment : null,
        ]);
        return implode(', ', $parts);
    }

    /**
     * Нормализация названия улицы для сравнения/поиска дублей.
     * Компания образована слиянием ~10 провайдеров, у каждого была своя учётная
     * система: одни всегда писали "ул. Чапаева", другие (например, весь импорт
     * по Макеевке) — всегда без префикса ("Чапаева"). Это разные форматы одного
     * и того же типа улицы, а не опечатки — префикс здесь просто отбрасывается,
     * само название НЕ переписывается в БД этим методом (только для сравнения).
     */
    public static function normalizeStreet(?string $street): string
    {
        $s = mb_strtolower(trim((string) $street));
        $s = preg_replace('/\s+/u', ' ', $s);
        $s = str_replace('ё', 'е', $s);

        $prefixes = [
            'ул\.?,?', 'улица',
            'пр-т', 'пр\.?', 'проспект',
            'пер\.?', 'переулок',
            'бул\.?', 'блв\.?', 'б-р', 'бульвар',
            'мкрн\.?', 'микрорайон',
            'кв-л', 'квартал',
            'пос\.?', 'поселок',
            'с\.?', 'село',
        ];
        $pattern = '/^(' . implode('|', $prefixes) . ')\s+/u';
        $s = preg_replace($pattern, '', $s ?? '');

        return trim($s ?? '');
    }

    /**
     * Нормализация названия города для поиска дублей/плодения при создании
     * (см. память проекта: оператор выбрал тип "Город" + вписал "Макеевка"
     * -> получил отдельную строку "Город Макеевка" вместо существующей
     * "Макеевка"). Тот же принцип, что и normalizeStreet(): префикс типа
     * отбрасывается только для сравнения, само название в БД не переписывается.
     */
    public static function normalizeCity(?string $city): string
    {
        $s = mb_strtolower(trim((string) $city));
        $s = preg_replace('/\s+/u', ' ', $s);
        $s = str_replace('ё', 'е', $s);

        // Сокращения с точкой ("г.", "о.", "с.") -- точка однозначно
        // маркер сокращения, поэтому пробел после неё необязателен (бывает
        // слитно: "о.Макеевка"). Полные слова без точки ("город", "село")
        // требуют пробела всегда, иначе откусывают первую букву у городов,
        // которые просто НАЧИНАЮТСЯ на ту же букву (напр. "Сердитое",
        // "Горловка" -- без обязательного пробела первое "с"/"г" само по
        // себе ошибочно считалось бы префиксом).
        $dotted = ['г\.о\.', 'г\.', 'о\.', 'пос\.', 'с\.', 'пгт\.', 'х\.'];
        $words  = ['городской округ', 'город', 'посел[оё]к', 'село',
                   'хутор', 'ст-ца', 'станица'];
        $dottedPattern = '/^(' . implode('|', $dotted) . ')\s*/u';
        $wordPattern   = '/^(' . implode('|', $words) . ')\s+/u';
        for ($i = 0; $i < 3; $i++) {
            $before = $s;
            $s = preg_replace($dottedPattern, '', $s ?? '');
            $s = preg_replace($wordPattern, '', $s ?? '');
            if ($s === $before) break;
        }

        return trim($s ?? '');
    }

    /**
     * Левенштейн, корректный для многобайтовых (кириллица) строк -- встроенный
     * levenshtein() в PHP считает по байтам, а не по символам.
     */
    private static function levenshteinMb(string $a, string $b): int
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $la = count($a);
        $lb = count($b);
        $d = range(0, $lb);
        for ($i = 1; $i <= $la; $i++) {
            $prev = $d[0];
            $d[0] = $i;
            for ($j = 1; $j <= $lb; $j++) {
                $tmp  = $d[$j];
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$j] = min($d[$j] + 1, $d[$j - 1] + 1, $prev + $cost);
                $prev = $tmp;
            }
        }
        return $d[$lb];
    }

    /**
     * Находит среди уже известных городов ($existingCities: нормализованное имя
     * => каноническое написание) тот же город, записанный с опечаткой --
     * при синхронизации из биллинга нельзя требовать подтверждения
     * администратора на каждую новую запись (авторитетный источник,
     * структурированные данные, не вольный текст оператора), поэтому вместо точного
     * совпадения normalizeCity() ищем:
     *  1) точное совпадение после нормализации (как раньше);
     *  2) опечатку -- короткая Левенштейн-дистанция относительно длины
     *     строки (лишняя/пропущенная/переставленная буква);
     *  3) сдвоенное написание -- известное название целиком входит в строку
     *     отдельным словом (напр. "г.о. Макеевка г. Макеевка").
     * Возвращает каноническое написание, либо null, если это действительно
     * новый город.
     */
    public static function resolveCityName(string $city, array $existingCities): ?string
    {
        $norm = self::normalizeCity($city);
        if ($norm === '') return null;

        if (isset($existingCities[$norm])) {
            return $existingCities[$norm];
        }

        if (mb_strlen($norm) >= 4) {
            $bestKey  = null;
            $bestDist = null;
            foreach (array_keys($existingCities) as $key) {
                if ($key === '' || mb_strlen($key) < 4) continue;
                if (abs(mb_strlen($key) - mb_strlen($norm)) > 3) continue;
                $dist = self::levenshteinMb($key, $norm);
                $threshold = max(1, (int) floor(min(mb_strlen($key), mb_strlen($norm)) * 0.2));
                if ($dist <= $threshold && ($bestDist === null || $dist < $bestDist)) {
                    $bestKey  = $key;
                    $bestDist = $dist;
                }
            }
            if ($bestKey !== null) {
                return $existingCities[$bestKey];
            }

            foreach ($existingCities as $key => $canonical) {
                if ($key === '' || mb_strlen($key) < 4) continue;
                if (preg_match('/(?:^|\s)' . preg_quote($key, '/') . '(?:\s|$)/u', $norm)) {
                    return $canonical;
                }
            }
        }

        return null;
    }

    /**
     * Биллинг иногда присылает в поле "улица" сразу номер дома и описание
     * торговой точки/гаража одной строкой ("Квартал 18/Палатка") вместо трёх
     * отдельных полей -- типичная история для коммерческих абонентов (ларьки,
     * гаражные кооперативы). Распознаёт этот паттерн, ТОЛЬКО если "база" уже
     * совпадает с известной, хорошо представленной улицей/кварталом в этом городе
     * (иначе рискуем разрезать настоящее составное имя квартала вроде "28/33").
     * $cityCanonStreets -- карта normalizeStreet() => ['street' => каноническое написание, ...]
     * для ОДНОГО города. Возвращает [улица, дом, доп.описание] либо null.
     */
    public static function splitEmbeddedBuilding(string $street, array $cityCanonStreets): ?array
    {
        if (!preg_match('/^(.+?)\s+(\d+[a-zA-Zа-яё1-ЯЁ]{0,3})\/(.+)$/u', $street, $m)) {
            return null;
        }
        [, $base, $num, $rest] = $m;
        $rest = trim($rest);
        if ($rest === '' || preg_match('/^\d+[a-zA-Zа-яё1-ЯЁ]{0,3}$/u', $rest)) {
            return null;
        }
        $baseNorm = self::normalizeStreet($base);
        if ($baseNorm === '' || !isset($cityCanonStreets[$baseNorm])) {
            return null;
        }
        return [$cityCanonStreets[$baseNorm]['street'], $num, $rest];
    }

    /**
     * Тот же дом иногда заведён в биллинге двумя разными обозначениями литера
     * ("4, лит. 6" и "4/6" -- одно и то же здание). Запрос делается только при
     * срабатывании паттерна (редко), скоп всегда одна улица -- дешёво.
     * Возвращает уже известное каноническое написание, если нашлось, иначе -- входную строку как есть.
     */
    public static function resolveBuildingName(string $city, string $street, string $building): string
    {
        $b = trim($building);
        if (!preg_match('/^(\d+)\s*,?\s*лит\.?\s*([a-zA-Zа-яё1-ЯЁ 0-9]+)$/ui', $b, $m)) {
            return $b;
        }
        $num = $m[1];
        $suf = mb_strtolower(trim($m[2]));
        $candidates = [
            mb_strtolower("{$num}/{$suf}"),
            mb_strtolower("{$num}{$suf}"),
            mb_strtolower("{$num}-{$suf}"),
        ];

        $existing = self::where('city', $city)->where('street', $street)
            ->distinct()->pluck('building');
        foreach ($existing as $e) {
            if (in_array(mb_strtolower(trim((string) $e)), $candidates, true)) {
                return $e;
            }
        }
        return $b;
    }

    /** Скоуп поиска по всем текстовым полям */
    /**
     * Умный поиск: "Малин 15 22" найдёт "ул. Малиновского д. 15 кв. 22"
     * Каждое слово запроса ищется во всех полях (AND между словами, LIKE с обеих сторон)
     */
    public function scopeSearch($query, string $term)
    {
        $words = array_values(array_filter(explode(' ', trim($term))));
        if (empty($words)) return $query;

        foreach ($words as $word) {
            $like = "%{$word}%";
            $query->where(function ($q) use ($word, $like) {
                $q->where('street',           'like', $like)
                  ->orWhere('city',            'like', $like)
                  ->orWhere('building',        'like', $like)
                  ->orWhere('subscriber_name', 'like', $like)
                  ->orWhere('phone',           'like', $like)
                  ->orWhere('contract_no',     'like', $like);
            });
        }

        return $query;
    }
}
