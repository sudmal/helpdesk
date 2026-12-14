<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketType extends Model
{
    protected $fillable = ['name', 'color', 'is_active', 'sort_order', 'allows_promotion', 'connection_only'];
    protected $casts = ['is_active' => 'boolean', 'allows_promotion' => 'boolean', 'connection_only' => 'boolean'];

    public function getAllowsPromotionAttribute(mixed $value): bool
    {
        return (bool) $value || (bool) $this->connection_only;
    }

    public function scopeSelectable($query, ?int $currentTypeId = null)
    {
        return $query->where(function ($types) use ($currentTypeId) {
            $types->where('connection_only', false);
            if ($currentTypeId !== null) {
                $types->orWhere('id', $currentTypeId);
            }
        });
    }

    public function scopeOptionsFor($query, int $currentTypeId)
    {
        return $query->selectable($currentTypeId)
            ->where(fn ($types) => $types->where('is_active', true)->orWhere('id', $currentTypeId))
            ->orderBy('sort_order');
    }

    public static function selectionRule(?int $currentTypeId = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($currentTypeId): void {
            if (!static::selectable($currentTypeId)->whereKey($value)->exists()) {
                $fail('Для подключения и переключения на PON используйте раздел «Подключения».');
            }
        };
    }

    public function tickets(): HasMany { return $this->hasMany(Ticket::class, 'type_id'); }

    public function scopeActive($query) { return $query->where('is_active', true)->orderBy('sort_order'); }
}
