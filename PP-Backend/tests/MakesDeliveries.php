<?php

namespace Tests;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Deliveries;
use App\Services\DeliveryException;
use Closure;
use Illuminate\Support\Str;

/** An order on its way out, and the people around it. */
trait MakesDeliveries
{
    private function person(string $name, string $role = 'customer'): User
    {
        return User::forceCreate([
            'name' => $name,
            'email' => Str::slug($name).'@example.test',
            'password' => 'secret123',
            'role' => $role,
        ]);
    }

    private function orderFrom(User $customer, array $attributes = []): Order
    {
        return Order::create($attributes + [
            'user_id' => $customer->id,
            'order_number' => 'PF-TEST-'.uniqid(),
            'status' => 'confirmed',
            'total' => 19.50,
            'delivery_address' => 'No. 42, St. 271, Boeng Tumpun',
            'contact_phone' => '012 345 678',
            'delivery_notes' => 'Blue gate',
            'delivery_option' => 'standard',
            'latitude' => 11.5449,
            'longitude' => 104.8922,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
        ])->refresh();
    }

    /** Sent out, and as far along as `$status`. */
    private function deliveryOf(Order $order, ?User $driver = null, string $status = 'accepted'): Delivery
    {
        $deliveries = app(Deliveries::class);
        $delivery = $deliveries->markReady($order, $driver);

        return $status === 'pickedUp' ? $deliveries->pickUp($delivery, $driver) : $delivery->refresh();
    }

    private function assertRefused(string $message, Closure $step): void
    {
        try {
            $step();
        } catch (DeliveryException $e) {
            $this->assertSame($message, $e->getMessage());

            return;
        }

        $this->fail("Expected to be told: {$message}");
    }
}
