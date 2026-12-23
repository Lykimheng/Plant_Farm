<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One slide of the carousel at the top of Home in the app. */
class Banner extends Model
{
    protected $fillable = ['image', 'description', 'sort_order', 'is_active', 'plant_id'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active'  => 'boolean',
            'plant_id'   => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // a new banner goes last; admins drag the list into order
        static::creating(function (Banner $banner) {
            $banner->sort_order ??= (int) static::max('sort_order') + 1;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Full public URL for the stored image filename. */
    public function imageUrl(): string
    {
        return url('uploads/banners/'.rawurlencode($this->image));
    }

    /** The plant whose page the banner opens, if any. */
    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }
}
