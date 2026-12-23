<?php

namespace App\Observers;

use App\Jobs\SendOrderPush;
use App\Models\AppNotification;
use App\Models\Order;
use App\Models\PushDevice;
use App\Services\ApplePush;
use App\Services\Deliveries;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for customer order notifications, so they fire the
 * same way whether an order changes via the mobile API or the admin panel.
 *
 * The app translates the English sentences with its own string catalog, push
 * notifications with lang/km.json. A changed sentence has to change there too.
 */
class OrderObserver
{
    /** Status transitions that notify the customer. */
    private const STATUS_MESSAGES = [
        'confirmed' => ['Order Confirmed', 'Your order has been confirmed!', 'orderConfirmed'],
        'inTransit' => ['Order on the Way', 'Your order is on the way!', 'orderOnTheWay'],
        'cancelled' => ['Order Cancelled', 'Your order has been cancelled.', 'orderCancelled'],
        'rejected'  => ['Order Rejected', 'Sorry, your order was rejected.', 'orderRejected'],
        'delivered' => ['Order Delivered', 'Your order has been delivered!', 'orderDelivered'],
    ];

    public function created(Order $order): void
    {
        $this->notify($order, 'Order Placed', 'Your order #:number is pending confirmation.', 'orderPlaced');
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('payment_status') && $order->payment_status === 'paid') {
            $this->notify($order, 'Payment Received', 'We received your payment for order #:number.', 'paymentReceived');
        }

        if (! $order->wasChanged('status')) {
            return;
        }

        if (in_array($order->status, ['cancelled', 'rejected'], true)) {
            app(Deliveries::class)->stop($order);
        }

        if (! isset(self::STATUS_MESSAGES[$order->status])) {
            return;
        }

        [$title, $message, $type] = self::STATUS_MESSAGES[$order->status];

        $this->notify($order, $title, $message, $type);
    }

    private function notify(Order $order, string $title, string $message, string $type): void
    {
        // the order owns the user id — never trust a client-supplied one
        $notification = AppNotification::create([
            'user_id'  => $order->user_id,
            'order_id' => $order->id,
            'title'    => $title,
            'message'  => __($message, ['number' => $order->order_number], 'en'),
            'type'     => $type,
        ]);

        // only once the order is saved for good, and a problem here never undoes that
        DB::afterCommit(fn () => rescue(fn () => $this->push($notification, $message, $order->order_number)));
    }

    /** The same news on the lock screen of every phone the customer is signed in on. */
    private function push(AppNotification $notification, string $message, string $orderNumber): void
    {
        if (! app(ApplePush::class)->isConfigured()) {
            return;
        }

        foreach (PushDevice::signedIn()->where('user_id', $notification->user_id)->get() as $device) {
            SendOrderPush::dispatch($device, $notification, $message, $orderNumber);
        }
    }
}
