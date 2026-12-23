<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

/**
 * Note: the Notifiable trait is intentionally NOT used. This app has its own
 * `notifications` table with a custom shape, and Notifiable's morphMany would
 * collide with it.
 */
class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens;

    public const ROLES = [
        'customer' => 'Customer',
        'driver'   => 'Driver',
        'admin'    => 'Admin',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'location',
        'avatar',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // the original schema has created_at only, no updated_at
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        // The orders cascade in the database, which knows nothing about photos on
        // disk. A finished delivery stays for the driver's totals, without its
        // order or anything else that could point to the customer.
        static::deleting(function (User $user) {
            $deliveries = fn () => Delivery::whereIn('order_id', $user->orders()->select('id'));
            $photos = $deliveries()->whereNotNull('photo')->pluck('photo')->all();

            $deliveries()->where('status', '!=', 'delivered')->delete();
            $deliveries()->update(['photo' => null, 'failure_reason' => null]);

            DB::afterCommit(fn () => Storage::disk(Delivery::PHOTO_DISK)->delete($photos));
        });
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function myPlants()
    {
        return $this->hasMany(MyPlant::class);
    }

    public function appNotifications()
    {
        return $this->hasMany(AppNotification::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    /** People whose reviews this user has chosen not to see. */
    public function blockedUsers()
    {
        return $this->belongsToMany(self::class, 'user_blocks', 'user_id', 'blocked_user_id');
    }

    /** What this user has been given to deliver, not what they ordered. */
    public function deliveries()
    {
        return $this->hasMany(Delivery::class, 'driver_id');
    }

    /** From accepting to delivering, averaged over this month; null before the first one. */
    public function averageDeliveryMinutes(): ?float
    {
        return $this->deliveries()->deliveredThisMonth()->get()
            ->map(fn (Delivery $delivery) => $delivery->minutesTaken())
            ->filter(fn (?float $minutes) => $minutes !== null)
            ->avg();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isDriver(): bool
    {
        return $this->role === 'driver';
    }

    /** Gate for the Filament panels: the shop's own at /admin, the drivers' at /driver. */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin'  => $this->isAdmin(),
            'driver' => $this->isDriver(),
            default  => false,
        };
    }
}
