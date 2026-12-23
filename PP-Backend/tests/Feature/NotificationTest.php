<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Deliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\MakesDeliveries;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->person('Sopheap Kim');
    }

    public function test_every_notification_says_which_order_it_is_about(): void
    {
        $driver = $this->person('Dara Sok', 'driver');
        $delivered = $this->orderFrom($this->customer, ['status' => 'pending']);
        $rejected = $this->orderFrom($this->customer, ['status' => 'pending']);
        $cancelled = $this->orderFrom($this->customer, ['status' => 'pending']);

        $delivered->update(['status' => 'confirmed']);
        $rejected->update(['status' => 'rejected']);
        $delivery = $this->deliveryOf($delivered, $driver, 'pickedUp');
        $cancelled->update(['status' => 'cancelled']);
        app(Deliveries::class)->deliver($delivery, $driver, cashCollected: true);

        $this->assertEqualsCanonicalizing([
            [$delivered->order_number, 'orderPlaced'],
            [$delivered->order_number, 'orderConfirmed'],
            [$delivered->order_number, 'orderOnTheWay'],
            [$delivered->order_number, 'paymentReceived'],
            [$delivered->order_number, 'orderDelivered'],
            [$rejected->order_number, 'orderPlaced'],
            [$rejected->order_number, 'orderRejected'],
            [$cancelled->order_number, 'orderPlaced'],
            [$cancelled->order_number, 'orderCancelled'],
        ], $this->shown());
    }

    public function test_a_notification_stays_when_its_order_is_deleted(): void
    {
        $this->orderFrom($this->customer)->delete();

        $this->assertSame([[null, 'orderPlaced']], $this->shown());
    }

    /** @return list<array{?string, string}> what the app gets: the order to open and the kind of news */
    private function shown(): array
    {
        Sanctum::actingAs($this->customer);

        return array_map(
            fn (array $notification) => [$notification['order_number'], $notification['type']],
            $this->getJson('/api/notifications')->assertOk()->json('notifications'),
        );
    }
}
