<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['name', 'slug', 'short_name', 'color', 'sort_order'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
