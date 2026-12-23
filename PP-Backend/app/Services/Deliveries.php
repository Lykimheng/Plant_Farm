<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Takes an order from the shop to the customer's door. The driver portal and
 * the admin panel both go through here, so an order, its payment and its
 * delivery always agree.
 */
class Deliveries
{
    // confirmed by the shop and not finished yet
    private const OPEN_ORDERS = ['confirmed', 'preparing', 'inTransit'];

    public function __construct(private readonly OrderPayments $payments) {}

    public function canGoOut(Order $order): bool
    {
        return in_array($order->status, self::OPEN_ORDERS, true) && $order->delivery === null;
    }

    /** Still waiting to reach the customer, whether or not a driver has it right now. */
    public function isOpen(?Delivery $delivery): bool
    {
        return $delivery && ! $delivery->isFinished() && in_array($delivery->order?->status, self::OPEN_ORDERS, true);
    }

    /** Offers an order to the drivers, or gives it straight to one of them. */
    public function markReady(Order $order, ?User $driver = null): Delivery
    {
        $this->ensureIsDriver($driver);

        return DB::transaction(function () use ($order, $driver) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if (! $this->canGoOut($order)) {
                throw new DeliveryException($order->delivery
                    ? 'This order has already been sent out.'
                    : 'Only a confirmed order can be sent out.');
            }

            return $order->delivery()->create(['ready_at' => now()] + $this->givenTo($driver));
        });
    }

    /** Takes back an order nobody has accepted, for one sent out by mistake. */
    public function withdraw(Delivery $delivery): void
    {
        if (Delivery::whereKey($delivery->id)->where('status', 'ready')->delete() === 0) {
            throw new DeliveryException('A driver has already taken this delivery.');
        }
    }

    /**
     * The first driver wins. The condition is part of the UPDATE itself, so when
     * two drivers tap at the same moment the database lets only one change the row.
     */
    public function accept(Delivery $delivery, User $driver): Delivery
    {
        $this->ensureIsDriver($driver);

        $won = Delivery::whereKey($delivery->id)
            ->where('status', 'ready')
            ->whereNull('driver_id')
            ->update($this->givenTo($driver));

        $delivery = Delivery::find($delivery->id);

        // a second tap by the driver who already has it isn't a failure
        if ($won === 1 || ($delivery?->driver_id === $driver->id && $delivery->isInProgress())) {
            return $delivery;
        }

        throw new DeliveryException($delivery
            ? 'Another driver has already taken this delivery.'
            : 'The shop has withdrawn this delivery.');
    }

    /** The admin's choice of driver. With nobody chosen, every driver can accept it again. */
    public function assign(Delivery $delivery, ?User $driver): Delivery
    {
        $this->ensureIsDriver($driver);

        return $this->change($delivery, function (Delivery $delivery, Order $order) use ($driver) {
            if ($delivery->isFinished() || ! in_array($order->status, self::OPEN_ORDERS, true)) {
                throw new DeliveryException('This order is already finished.');
            }

            // choosing the same driver again shouldn't restart their times
            if ($delivery->isInProgress() && $delivery->driver_id === $driver?->id) {
                return;
            }

            $delivery->update($this->givenTo($driver));
        });
    }

    public function pickUp(Delivery $delivery, User $driver): Delivery
    {
        return $this->change($delivery, function (Delivery $delivery, Order $order) use ($driver) {
            $this->ensureIsWith($driver, $delivery);

            if ($delivery->status === 'pickedUp') {
                return;
            }

            $delivery->update(['status' => 'pickedUp', 'picked_up_at' => now()]);

            // saved through the model so OrderObserver tells the customer
            $order->update(['status' => 'inTransit']);
        });
    }

    /**
     * Finishes the order. Unpaid orders are paid for at the door, so the cash is
     * recorded and the order becomes paid along with it.
     *
     * @param  ?User  $driver  null when the shop records it for the driver
     */
    public function deliver(Delivery $delivery, ?User $driver, bool $cashCollected = false, ?string $photo = null): Delivery
    {
        $this->closeOnlinePayment($delivery);

        return $this->change($delivery, function (Delivery $delivery, Order $order) use ($driver, $cashCollected, $photo) {
            if ($driver) {
                $this->ensureIsWith($driver, $delivery);

                if ($delivery->status !== 'pickedUp') {
                    throw new DeliveryException('Mark this delivery as picked up first.');
                }
            } elseif ($delivery->isFinished() || ! in_array($order->status, self::OPEN_ORDERS, true)) {
                throw new DeliveryException('This order is already finished.');
            }

            $amount = $order->amountToCollect();

            if ($amount > 0 && ! $cashCollected) {
                throw new DeliveryException('$'.number_format($amount, 2).' still has to be collected for this order.');
            }

            if ($amount <= 0 && $cashCollected) {
                throw new DeliveryException("The customer has already paid online, so there's no cash to collect.");
            }

            // no driver had it on the road, so the customer got it from the shop
            if (! $delivery->isInProgress()) {
                $delivery->fill($this->givenTo(null));
            }

            $delivery->update([
                'status'            => 'delivered',
                'delivered_at'      => now(),
                'photo'             => $photo,
                'cash_collected'    => $amount > 0 ? $amount : null,
                // without a driver the shop took the cash itself
                'cash_handed_in_at' => $amount > 0 && $delivery->driver_id === null ? now() : null,
            ]);

            if ($amount > 0) {
                $order->fill(['payment_status' => 'paid', 'payment_method' => 'cod', 'paid_at' => now()]);
            }

            $order->status = 'delivered';
            $order->save();
        });
    }

    /** The order keeps its status: the shop decides whether it goes out again. */
    public function fail(Delivery $delivery, User $driver, string $reason): Delivery
    {
        return $this->change($delivery, function (Delivery $delivery) use ($driver, $reason) {
            $this->ensureIsWith($driver, $delivery);

            $delivery->update([
                'status'         => 'failed',
                'failed_at'      => now(),
                'failure_reason' => Str::limit(trim($reason), 250),
            ]);
        });
    }

    /**
     * A cancelled or rejected order has nothing left to deliver. If a driver
     * already has it, it stays in their history with the reason.
     */
    public function stop(Order $order): void
    {
        $order->delivery()->where('status', 'ready')->delete();

        $order->delivery()->inProgress()->update([
            'status'         => 'failed',
            'failed_at'      => now(),
            'failure_reason' => 'The shop cancelled this order.',
        ]);
    }

    public function cashToHandIn(User $driver): float
    {
        return (float) $driver->deliveries()->cashToHandIn()->sum('cash_collected');
    }

    /**
     * The driver has given the shop the cash they collected. The amount is the
     * one the admin counted, so a delivery finished in between isn't ticked off
     * with it.
     */
    public function receiveCash(User $driver, float $amount): void
    {
        DB::transaction(function () use ($driver, $amount) {
            $waiting = $driver->deliveries()->cashToHandIn()->lockForUpdate()->get();
            $total = round($waiting->sum('cash_collected'), 2);

            if (abs($total - $amount) > 0.001) {
                throw new DeliveryException("{$driver->name} now has \$".number_format($total, 2).' to hand in. Please count it again.');
            }

            Delivery::whereKey($waiting->modelKeys())->update(['cash_handed_in_at' => now()]);
        });
    }

    /** Why a driver's account can't be removed yet, or null when it can. */
    public function unfinishedBusiness(User $driver): ?string
    {
        if ($driver->deliveries()->inProgress()->exists()) {
            return "{$driver->name} still has a delivery to finish. Give it to another driver first.";
        }

        $cash = $this->cashToHandIn($driver);

        return $cash > 0
            ? "{$driver->name} still has \$".number_format($cash, 2).' in cash to hand in.'
            : null;
    }

    // MARK: - Helpers

    /** Runs one step with the order and its delivery locked, so nothing else moves them meanwhile. */
    private function change(Delivery $delivery, Closure $step): Delivery
    {
        return DB::transaction(function () use ($delivery, $step) {
            // always the order first, the same way round as cancelling one
            $order = Order::lockForUpdate()->find($delivery->order_id);
            $delivery = Delivery::lockForUpdate()->find($delivery->id);

            if (! $order || ! $delivery) {
                throw new DeliveryException('The shop has withdrawn this delivery.');
            }

            $step($delivery, $order);

            return $delivery;
        });
    }

    /** @return array<string, mixed> what a delivery looks like in a driver's hands, or in nobody's */
    private function givenTo(?User $driver): array
    {
        return [
            'status'       => $driver ? 'accepted' : 'ready',
            'driver_id'    => $driver?->id,
            'driver_name'  => $driver?->name,
            'accepted_at'  => $driver ? now() : null,
            'picked_up_at' => null,
        ];
    }

    private function ensureIsDriver(?User $driver): void
    {
        if ($driver && ! $driver->isDriver()) {
            throw new DeliveryException("{$driver->name} doesn't have a driver account.");
        }
    }

    private function ensureIsWith(User $driver, Delivery $delivery): void
    {
        if ($delivery->driver_id !== $driver->id || ! $delivery->isInProgress()) {
            throw new DeliveryException('This delivery is no longer yours. Check with the shop.');
        }
    }

    /** A KHQR code the customer still has open could be paid after the driver has the cash. */
    private function closeOnlinePayment(Delivery $delivery): void
    {
        $order = $delivery->order;

        if (! $order || $order->payment_status === 'paid') {
            return;
        }

        try {
            $this->payments->settle($order);
        } catch (PayWayException $e) {
            // the customer has paid in cash at the door, so that's recorded either way
            Log::warning("Couldn't close an open PayWay payment for a delivered order", [
                'order_id' => $order->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
