<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One of the cards near the end of Home in the app. */
class Perk extends Model
{
    protected $fillable = ['icon', 'title', 'title_km', 'subtitle', 'subtitle_km', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active'  => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // a new card goes last; admins drag the list into order
        static::creating(function (Perk $perk) {
            $perk->sort_order ??= (int) static::max('sort_order') + 1;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
