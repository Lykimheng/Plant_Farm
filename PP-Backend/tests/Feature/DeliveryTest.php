<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Deliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\MakesDeliveries;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    private Deliveries $deliveries;
    private User $customer;
    private User $dara;
    private User $maly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deliveries = app(Deliveries::class);
        $this->customer = $this->person('Sopheap Kim');
        $this->dara = $this->person('Dara Sok', 'driver');
        $this->maly = $this->person('Maly Chan', 'driver');
    }

    // MARK: - Accepting

    public function test_when_two_drivers_accept_at_once_only_the_first_gets_it(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer));

        // both phones still show it as waiting for a driver
        $onDarasPhone = Delivery::find($delivery->id);
        $onMalysPhone = Delivery::find($delivery->id);

        $this->deliveries->accept($onDarasPhone, $this->dara);
        $this->assertRefused(
            'Another driver has already taken this delivery.',
            fn () => $this->deliveries->accept($onMalysPhone, $this->maly),
        );

        $delivery->refresh();
        $this->assertSame('accepted', $delivery->status);
        $this->assertSame($this->dara->id, $delivery->driver_id);
        $this->assertSame('Dara Sok', $delivery->driver_name);
        $this->assertNotNull($delivery->accepted_at);
    }

    public function test_tapping_accept_twice_is_not_a_failure(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer));

        $first = $this->deliveries->accept($delivery, $this->dara)->accepted_at;
        $this->travel(5)->seconds();

        $this->assertEquals($first, $this->deliveries->accept($delivery, $this->dara)->accepted_at);
    }

    public function test_a_delivery_the_shop_took_back_cannot_be_accepted(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer));
        $this->deliveries->withdraw($delivery);

        $this->assertRefused('The shop has withdrawn this delivery.', fn () => $this->deliveries->accept($delivery, $this->dara));
    }

    public function test_a_delivery_a_driver_has_cannot_be_taken_back(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara);

        $this->assertRefused('A driver has already taken this delivery.', fn () => $this->deliveries->withdraw($delivery));
        $this->assertTrue($delivery->fresh()->exists);
    }

    public function test_only_drivers_can_have_deliveries(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer));

        $this->assertRefused("Sopheap Kim doesn't have a driver account.", fn () => $this->deliveries->accept($delivery, $this->customer));
        $this->assertRefused("Sopheap Kim doesn't have a driver account.", fn () => $this->deliveries->assign($delivery, $this->customer));
        $this->assertSame('ready', $delivery->fresh()->status);
    }

    // MARK: - Sending out

    public function test_only_confirmed_orders_go_out_and_only_once(): void
    {
        foreach (['pending', 'delivered', 'cancelled', 'rejected'] as $status) {
            $order = $this->orderFrom($this->customer, ['status' => $status]);
            $this->assertRefused('Only a confirmed order can be sent out.', fn () => $this->deliveries->markReady($order));
        }

        $order = $this->orderFrom($this->customer);
        $this->deliveries->markReady($order);
        $this->assertRefused('This order has already been sent out.', fn () => $this->deliveries->markReady($order));
        $this->assertSame(1, Delivery::count());
    }

    public function test_the_shop_can_give_a_delivery_to_another_driver(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');

        $this->deliveries->assign($delivery, $this->maly);

        $this->assertRefused(
            'This delivery is no longer yours. Check with the shop.',
            fn () => $this->deliveries->deliver($delivery, $this->dara, cashCollected: true),
        );
        $this->assertRefused('Mark this delivery as picked up first.', fn () => $this->deliveries->deliver($delivery, $this->maly, cashCollected: true));

        $this->deliveries->pickUp($delivery, $this->maly);
        $this->deliveries->deliver($delivery, $this->maly, cashCollected: true);
        $this->assertSame($this->maly->id, $delivery->fresh()->driver_id);
    }

    // MARK: - On the way and delivered

    public function test_picking_up_puts_the_order_on_its_way_and_tells_the_customer(): void
    {
        $order = $this->orderFrom($this->customer);

        $this->deliveryOf($order, $this->dara, 'pickedUp');

        $this->assertSame('inTransit', $order->fresh()->status);
        $this->assertSame(['orderPlaced', 'orderOnTheWay'], $this->notifications());
    }

    public function test_a_delivered_cash_order_is_marked_paid(): void
    {
        $order = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($order, $this->dara, 'pickedUp');

        $this->deliveries->deliver($delivery, $this->dara, cashCollected: true);

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);

        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(19.50, $delivery->cash_collected);
        $this->assertNotNull($delivery->delivered_at);
        $this->assertSame(19.50, $this->deliveries->cashToHandIn($this->dara));

        $this->assertSame(['orderPlaced', 'orderOnTheWay', 'paymentReceived', 'orderDelivered'], $this->notifications());
    }

    public function test_a_cash_order_is_not_delivered_until_the_cash_is_collected(): void
    {
        $order = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($order, $this->dara, 'pickedUp');

        $this->assertRefused('$19.50 still has to be collected for this order.', fn () => $this->deliveries->deliver($delivery, $this->dara));

        $this->assertSame('inTransit', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame('pickedUp', $delivery->fresh()->status);
    }

    public function test_an_order_paid_online_has_no_cash_to_collect(): void
    {
        $paidAt = now()->subHour()->startOfSecond();
        $order = $this->orderFrom($this->customer, ['payment_method' => 'khqr', 'payment_status' => 'paid', 'paid_at' => $paidAt]);
        $delivery = $this->deliveryOf($order, $this->dara, 'pickedUp');

        // the driver's page may have been open since before the customer paid
        $this->assertRefused(
            "The customer has already paid online, so there's no cash to collect.",
            fn () => $this->deliveries->deliver($delivery, $this->dara, cashCollected: true),
        );

        $this->deliveries->deliver($delivery, $this->dara);

        $this->assertNull($delivery->fresh()->cash_collected);
        $this->assertSame('khqr', $order->fresh()->payment_method);
        $this->assertEquals($paidAt, $order->fresh()->paid_at);
    }

    // MARK: - Not delivered

    public function test_a_failed_delivery_comes_back_to_the_shop_and_can_go_out_again(): void
    {
        $order = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($order, $this->dara, 'pickedUp');

        $this->deliveries->fail($delivery, $this->dara, "The customer didn't answer");

        $this->assertSame(['failed', "The customer didn't answer"], [$delivery->fresh()->status, $delivery->fresh()->failure_reason]);
        $this->assertSame('inTransit', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame([$delivery->id], Delivery::needsAttention()->pluck('id')->all());

        // back to every driver, and the next one starts afresh
        $this->deliveries->assign($delivery, null);
        $this->assertSame(['ready', null, null], array_values($delivery->fresh()->only('status', 'driver_id', 'picked_up_at')));
        $this->assertSame(0, Delivery::needsAttention()->count());

        $this->deliveries->accept($delivery, $this->maly);
        $this->deliveries->pickUp($delivery, $this->maly);
        $this->deliveries->deliver($delivery, $this->maly, cashCollected: true);

        $this->assertSame('delivered', $order->fresh()->status);
        // the customer already knew it was on its way
        $this->assertSame(['orderPlaced', 'orderOnTheWay', 'paymentReceived', 'orderDelivered'], $this->notifications());
    }

    public function test_cancelling_an_order_takes_it_off_the_road(): void
    {
        $waiting = $this->orderFrom($this->customer);
        $this->deliveryOf($waiting);
        $accepted = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($accepted, $this->dara);

        $waiting->update(['status' => 'cancelled']);
        $accepted->update(['status' => 'cancelled']);

        $this->assertNull($waiting->fresh()->delivery);
        $this->assertSame(['failed', 'The shop cancelled this order.'], [$delivery->fresh()->status, $delivery->fresh()->failure_reason]);
        // there's nothing left for the shop to sort out
        $this->assertSame(0, Delivery::needsAttention()->count());
        $this->assertRefused('This order is already finished.', fn () => $this->deliveries->assign($delivery, $this->maly));
    }

    // MARK: - Recorded by the shop

    public function test_the_shop_can_finish_a_delivery_for_a_driver_on_the_road(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');

        $this->deliveries->deliver($delivery, null, cashCollected: true);

        $this->assertSame($this->dara->id, $delivery->fresh()->driver_id);
        $this->assertSame(19.50, $this->deliveries->cashToHandIn($this->dara));
    }

    public function test_cash_paid_at_the_shop_is_not_added_to_a_drivers(): void
    {
        $neverTaken = $this->deliveryOf($this->orderFrom($this->customer));
        $this->deliveries->deliver($neverTaken, null, cashCollected: true);

        $givenUp = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $this->deliveries->fail($givenUp, $this->dara, "The customer didn't answer");
        $this->deliveries->deliver($givenUp, null, cashCollected: true);

        $this->assertNull($givenUp->fresh()->driver_id);
        $this->assertNotNull($givenUp->fresh()->cash_handed_in_at);
        $this->assertSame(0.0, $this->deliveries->cashToHandIn($this->dara));
        $this->assertSame(2, Order::where('payment_status', 'paid')->count());
    }

    // MARK: - Cash and totals

    public function test_handing_in_cash_clears_exactly_what_was_counted(): void
    {
        $this->finished($this->dara);

        // another delivery finishes while the admin is counting
        $this->finished($this->dara);
        $this->assertRefused(
            'Dara Sok now has $39.00 to hand in. Please count it again.',
            fn () => $this->deliveries->receiveCash($this->dara, 19.50),
        );
        $this->assertSame(39.0, $this->deliveries->cashToHandIn($this->dara));

        $this->deliveries->receiveCash($this->dara, 39.0);
        $this->assertSame(0.0, $this->deliveries->cashToHandIn($this->dara));
    }

    public function test_today_starts_at_midnight_at_the_shop(): void
    {
        config(['shop.timezone' => 'Asia/Phnom_Penh']);

        // 1 January at 00:30 in Phnom Penh is still 31 December in UTC
        $this->travelTo('2026-12-31 16:30:00');
        $this->finished($this->dara);
        $this->travelTo('2026-12-31 17:30:00');
        $this->finished($this->dara);

        $this->assertSame(1, $this->dara->deliveries()->deliveredToday()->count());
        $this->assertSame(1, $this->dara->deliveries()->deliveredThisMonth()->count());
    }

    public function test_average_time_runs_from_accepting_to_delivering(): void
    {
        $this->travelTo('2026-12-15 03:00:00');

        foreach ([20, 40] as $minutes) {
            $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
            $this->travel($minutes)->minutes();
            $this->deliveries->deliver($delivery, $this->dara, cashCollected: true);
        }

        $this->assertSame(30.0, $this->dara->averageDeliveryMinutes());
        $this->assertSame(['30 min', '1 h 12 min', null], [
            Delivery::formatMinutes(30.0), Delivery::formatMinutes(71.6), Delivery::formatMinutes($this->maly->averageDeliveryMinutes()),
        ]);
    }

    // MARK: - Deleted accounts

    public function test_deleting_a_driver_keeps_what_they_delivered(): void
    {
        $delivery = $this->finished($this->dara);
        $this->deliveries->receiveCash($this->dara, 19.50);

        $this->dara->delete();

        $delivery->refresh();
        $this->assertNull($delivery->driver_id);
        $this->assertSame('Dara Sok', $delivery->driverFullName());
        $this->assertSame('delivered', $delivery->status);
    }

    public function test_deleting_a_customer_keeps_the_drivers_totals_but_nothing_about_the_customer(): void
    {
        Storage::fake(Delivery::PHOTO_DISK);
        Storage::disk(Delivery::PHOTO_DISK)->put('deliveries/door.jpg', 'picture');

        $done = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $this->deliveries->fail($done, $this->dara, "Sopheap wasn't at No. 42");
        $this->deliveries->assign($done, $this->dara);
        $this->deliveries->pickUp($done, $this->dara);
        $this->deliveries->deliver($done, $this->dara, cashCollected: true, photo: 'deliveries/door.jpg');
        $waiting = $this->deliveryOf($this->orderFrom($this->customer));

        $this->customer->delete();

        $this->assertSame([null, null, null], array_values($done->fresh()->only('order_id', 'photo', 'failure_reason')));
        $this->assertSame(1, $this->dara->deliveries()->where('status', 'delivered')->count());
        $this->assertSame(19.50, $this->deliveries->cashToHandIn($this->dara));
        $this->assertNull($waiting->fresh());
        Storage::disk(Delivery::PHOTO_DISK)->assertMissing('deliveries/door.jpg');
    }

    // MARK: - Helpers

    private function finished(User $driver): Delivery
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $driver, 'pickedUp');

        return $this->deliveries->deliver($delivery, $driver, cashCollected: true);
    }

    /** @return list<string> */
    private function notifications(): array
    {
        return AppNotification::where('user_id', $this->customer->id)->orderBy('id')->pluck('type')->all();
    }
}
