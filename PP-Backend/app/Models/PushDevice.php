<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;

/** A signed-in iPhone that gets push notifications about its owner's orders. */
class PushDevice extends Model
{
    // Apple runs two servers: one for builds run from Xcode, one for TestFlight and the App Store
    public const ENVIRONMENTS = ['sandbox', 'production'];

    public const LANGUAGES = ['en', 'km'];

    protected $fillable = ['user_id', 'access_token_id', 'token', 'environment', 'language'];

    protected function casts(): array
    {
        return [
            'user_id'         => 'integer',
            'access_token_id' => 'integer',
        ];
    }

    public function signIn()
    {
        return $this->belongsTo(PersonalAccessToken::class, 'access_token_id');
    }

    /** Leaves out phones whose sign-in has run out: the app there will ask for the password again. */
    public function scopeSignedIn(Builder $query): void
    {
        $minutes = (int) config('sanctum.expiration');

        $query->whereHas('signIn', fn (Builder $signIn) => $signIn
            ->when($minutes > 0, fn (Builder $signIn) => $signIn->where('created_at', '>', now()->subMinutes($minutes))));
    }
}
