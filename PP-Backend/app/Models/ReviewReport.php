<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer flagging someone else's review for the admins to look at. */
class ReviewReport extends Model
{
    public const REASONS = ['spam', 'offensive', 'misleading', 'other'];

    protected $fillable = ['review_id', 'user_id', 'reason'];

    // created_at only, filled in by the database
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
