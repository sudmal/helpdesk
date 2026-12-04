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

        $prefixes = [
            'г\.?', 'город',
            'пос\.?', 'посел[оё]к',
            'с\.?', 'село',
            'пгт\.?',
            'х\.?', 'хутор',
            'ст-ца', 'станица',
        ];
        $pattern = '/^(' . implode('|', $prefixes) . ')\s+/u';
        $s = preg_replace($pattern, '', $s ?? '');

        return trim($s ?? '');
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
