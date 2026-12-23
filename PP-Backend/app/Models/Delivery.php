<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Getting one order to its customer. App\Services\Deliveries moves it along;
 * nothing else should change `status`, or the order and its payment fall out
 * of step with it.
 */
class Delivery extends Model
{
    public const STATUSES = [
        'ready'     => 'Waiting for a driver',
        'accepted'  => 'Accepted',
        'pickedUp'  => 'On the way',
        'delivered' => 'Delivered',
        'failed'    => 'Not delivered',
    ];

    public const STATUS_COLORS = [
        'ready'     => 'warning',
        'accepted'  => 'info',
        'pickedUp'  => 'primary',
        'delivered' => 'success',
        'failed'    => 'danger',
    ];

    /** A driver has it and hasn't finished. */
    public const IN_PROGRESS = ['accepted', 'pickedUp'];

    // private: these are photos of customers' homes
    public const PHOTO_DISK = 'local';

    protected $fillable = [
        'order_id', 'driver_id', 'driver_name', 'status',
        'ready_at', 'accepted_at', 'picked_up_at', 'delivered_at', 'failed_at',
        'failure_reason', 'photo', 'cash_collected', 'cash_handed_in_at',
    ];

    // each step has a time of its own
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'order_id'          => 'integer',
            'driver_id'         => 'integer',
            'ready_at'          => 'datetime',
            'accepted_at'       => 'datetime',
            'picked_up_at'      => 'datetime',
            'delivered_at'      => 'datetime',
            'failed_at'         => 'datetime',
            'cash_collected'    => 'float',
            'cash_handed_in_at' => 'datetime',
        ];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function isInProgress(): bool
    {
        return in_array($this->status, self::IN_PROGRESS, true);
    }

    public function isFinished(): bool
    {
        return $this->status === 'delivered';
    }

    /** The account's name, or the one saved with the delivery once the account is gone. */
    public function driverFullName(): ?string
    {
        return $this->driver?->name ?? $this->driver_name;
    }

    /** All the customer is told about who's coming. */
    public function driverFirstName(): ?string
    {
        $name = trim((string) $this->driverFullName());

        return $name === '' ? null : Str::before($name, ' ');
    }

    public function minutesTaken(): ?float
    {
        return $this->accepted_at && $this->delivered_at
            ? $this->accepted_at->diffInMinutes($this->delivered_at)
            : null;
    }

    /** "34 min" or "1 h 12 min". */
    public static function formatMinutes(?float $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        $minutes = (int) round($minutes);

        return $minutes < 60 ? "{$minutes} min" : intdiv($minutes, 60).' h '.($minutes % 60).' min';
    }

    public function scopeInProgress(Builder $query): void
    {
        $query->whereIn('status', self::IN_PROGRESS);
    }

    /** Not delivered, and the order is still waiting for someone to sort it out. */
    public function scopeNeedsAttention(Builder $query): void
    {
        $query->where('status', 'failed')
            ->whereHas('order', fn (Builder $order) => $order->whereNotIn('status', ['delivered', 'cancelled', 'rejected']));
    }

    /** Since midnight at the shop, which isn't midnight in the database's UTC. */
    public function scopeDeliveredToday(Builder $query): void
    {
        $query->where('delivered_at', '>=', now(config('shop.timezone'))->startOfDay()->utc());
    }

    public function scopeDeliveredThisMonth(Builder $query): void
    {
        $query->where('delivered_at', '>=', now(config('shop.timezone'))->startOfMonth()->utc());
    }

    /** Cash a driver collected and hasn't given to the shop yet. */
    public function scopeCashToHandIn(Builder $query): void
    {
        $query->where('cash_collected', '>', 0)->whereNull('cash_handed_in_at');
    }
}
