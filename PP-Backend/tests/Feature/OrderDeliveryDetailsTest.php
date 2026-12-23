<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Plant;
use App\Models\User;
use App\Services\Deliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\MakesDeliveries;
use Tests\TestCase;

/** What the app sends for the driver at checkout, and what it shows the customer afterwards. */
class OrderDeliveryDetailsTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    private User $customer;
    private Plant $plant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->person('Sopheap Kim');
        Sanctum::actingAs($this->customer);

        $this->plant = Plant::create([
            'image' => 'test.png', 'name' => 'Monstera', 'type' => 'Indoor',
            'type_plant' => 'indoorPlant', 'price' => 18, 'description' => 'Test plant.',
        ]);
    }

    // MARK: - Checkout

    public function test_what_the_driver_needs_is_saved_with_the_order(): void
    {
        $this->placeOrder([
            'contact_phone' => '+855 12 345 678',
            'delivery_notes' => 'Blue gate opposite the pharmacy',
            'delivery_option' => 'express',
            'latitude' => 11.5449123,
            'longitude' => 104.8922456,
        ])->assertOk();

        $order = Order::sole();
        $this->assertSame('+855 12 345 678', $order->contact_phone);
        $this->assertSame('Blue gate opposite the pharmacy', $order->delivery_notes);
        $this->assertSame('express', $order->delivery_option);
        $this->assertEqualsWithDelta(11.5449123, $order->latitude, 0.0000001);
        $this->assertEqualsWithDelta(104.8922456, $order->longitude, 0.0000001);
    }

    public function test_notes_and_location_can_be_left_out(): void
    {
        $this->placeOrder()->assertOk();

        $order = Order::sole();
        $this->assertNull($order->delivery_notes);
        $this->assertFalse($order->hasLocation());
        $this->assertSame('standard', $order->delivery_option);
    }

    public function test_a_phone_number_is_required(): void
    {
        foreach ([null, '', '   ', '123', 'call me', '012 345 678 ext 9', '12345678901234567'] as $phone) {
            $this->placeOrder(['contact_phone' => $phone])
                ->assertStatus(422)
                ->assertExactJson(['success' => false, 'message' => 'Add a phone number the driver can call you on.']);
        }

        $this->assertSame(0, Order::count());
    }

    public function test_an_impossible_location_is_refused(): void
    {
        foreach ([[91, 104], [11, 181], ['here', 'there'], [11.5, null], [null, 104.9], [[11.5], 104.9]] as [$latitude, $longitude]) {
            $this->placeOrder(['latitude' => $latitude, 'longitude' => $longitude])
                ->assertStatus(422)
                ->assertJson(['success' => false, 'message' => 'The delivery location is not valid.']);
        }

        $this->assertSame(0, Order::count());
    }

    public function test_notes_have_a_limit(): void
    {
        // Khmer letters take three bytes each, so this also checks that characters are counted
        $this->placeOrder(['delivery_notes' => str_repeat('ផ', 500)])->assertOk();
        $this->placeOrder(['delivery_notes' => str_repeat('ផ', 501)])->assertStatus(422);
    }

    // MARK: - Following the delivery

    public function test_an_order_that_has_not_gone_out_has_no_delivery(): void
    {
        $this->orderFrom($this->customer);

        $this->getJson('/api/orders')->assertOk()
            ->assertJsonPath('orders.0.delivery', null)
            ->assertJsonPath('orders.0.contact_phone', '012 345 678')
            ->assertJsonPath('orders.0.latitude', 11.5449);
    }

    public function test_the_customer_sees_who_is_coming_but_only_by_first_name(): void
    {
        $driver = $this->person('Dara Sok', 'driver');
        $this->deliveryOf($this->orderFrom($this->customer), $driver, 'pickedUp');

        $response = $this->getJson('/api/orders')->assertOk()
            ->assertJsonPath('orders.0.status', 'inTransit')
            ->assertJsonPath('orders.0.delivery.status', 'pickedUp')
            ->assertJsonPath('orders.0.delivery.driver_name', 'Dara')
            ->assertJsonPath('orders.0.delivery.delivered_at', null);

        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $response->json('orders.0.delivery.picked_up_at'));
        $this->assertStringNotContainsString('Sok', $response->content());
        $this->assertStringNotContainsString($driver->email, $response->content());
    }

    public function test_the_photo_only_opens_through_the_link_the_customer_gets(): void
    {
        Storage::fake(Delivery::PHOTO_DISK);
        Storage::disk(Delivery::PHOTO_DISK)->put('deliveries/door.jpg', 'picture');

        $driver = $this->person('Dara Sok', 'driver');
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $driver, 'pickedUp');
        app(Deliveries::class)->deliver($delivery, $driver, cashCollected: true, photo: 'deliveries/door.jpg');

        $url = $this->getJson('/api/orders')->json('orders.0.delivery.photo_url');

        $this->assertStringContainsString('deliveries/door.jpg', $url);
        // the same all day, so the app downloads the picture once
        $this->travel(5)->seconds();
        $this->assertSame($url, $this->getJson('/api/orders')->json('orders.0.delivery.photo_url'));

        // nobody else's order shows it
        Sanctum::actingAs($this->person('Vanna Prak'));
        $this->getJson('/api/orders')->assertJsonPath('orders', []);
    }

    // MARK: - Roles

    public function test_signing_up_never_gives_a_role(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/register', [
            'name' => 'Sneaky', 'email' => 'sneaky@example.test', 'password' => 'secret123', 'location' => 'Phnom Penh',
            'role' => 'admin', 'is_admin' => true,
        ]);

        $this->assertSame('customer', User::where('email', 'sneaky@example.test')->sole()->role);
    }

    // MARK: - Helpers

    private function placeOrder(array $details = [])
    {
        return $this->postJson('/api/orders', $details + [
            'order_number' => 'PF-TEST-'.uniqid(),
            'delivery_address' => 'No. 42, St. 271, Boeng Tumpun',
            'contact_phone' => '012 345 678',
            'items' => [['plant_id' => $this->plant->id, 'quantity' => 1]],
        ]);
    }
}
