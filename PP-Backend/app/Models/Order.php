<?php

namespace App\Models;

use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(OrderObserver::class)]
class Order extends Model
{
    protected $fillable = [
        'user_id', 'order_number', 'status', 'total', 'delivery_address',
        'contact_phone', 'delivery_notes', 'delivery_option', 'latitude', 'longitude',
        'payment_method', 'payment_status', 'paid_at',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'total'      => 'float',
            'user_id'    => 'integer',
            'latitude'   => 'float',
            'longitude'  => 'float',
            'created_at' => 'datetime',
            'paid_at'    => 'datetime',
        ];
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function delivery()
    {
        return $this->hasOne(Delivery::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** What the driver has to collect at the door; nothing once the order is paid. */
    public function amountToCollect(): float
    {
        return $this->payment_status === 'paid' ? 0.0 : $this->total;
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
