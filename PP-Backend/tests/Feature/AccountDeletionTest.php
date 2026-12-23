<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\MyPlant;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Plant;
use App\Models\Review;
use App\Models\User;
use App\Services\Deliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\MakesDeliveries;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::forceCreate([
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'password' => 'secret123',
        ]);
        $this->token = $this->user->createToken('ios-app')->plainTextToken;
    }

    public function test_deleting_needs_a_token(): void
    {
        $this->deleteJson('/api/user', ['password' => 'secret123'])->assertUnauthorized();

        $this->assertTrue(User::whereKey($this->user->id)->exists());
    }

    public function test_a_wrong_password_deletes_nothing(): void
    {
        $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'not-it'])
            ->assertStatus(422)
            ->assertExactJson(['success' => false, 'message' => 'That password is incorrect.']);

        $this->withToken($this->token)->deleteJson('/api/user')->assertStatus(422);
        $this->withToken($this->token)->deleteJson('/api/user', ['password' => str_repeat('a', 200)])->assertStatus(422);

        $this->assertTrue(User::whereKey($this->user->id)->exists());
    }

    public function test_the_account_and_everything_it_owns_is_removed(): void
    {
        $other = User::forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'secret123']);
        $plant = $this->catalogPlant();

        $order = $this->orderFor($this->user, 'delivered');
        OrderItem::create(['order_id' => $order->id, 'plant_id' => $plant->id, 'plant_name' => 'Monstera', 'price' => 18, 'quantity' => 1]);
        $othersOrder = $this->orderFor($other, 'delivered');

        MyPlant::create(['user_id' => $this->user->id, 'name' => 'My fern']);
        Review::create(['plant_id' => $plant->id, 'user_id' => $this->user->id, 'rating' => 1, 'body' => 'Mine']);
        Review::create(['plant_id' => $plant->id, 'user_id' => $other->id, 'rating' => 5, 'body' => 'Theirs']);
        $this->user->blockedUsers()->attach($other->id);
        DB::table('password_reset_tokens')->insert(['email' => $this->user->email, 'token' => 'x', 'created_at' => now()]);

        $avatar = public_path('uploads/avatars/account-deletion-test.jpg');
        file_put_contents($avatar, 'jpg');
        $this->user->update(['avatar' => 'account-deletion-test.jpg']);

        $this->assertSame(3.0, (float) $plant->fresh()->rating);

        $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'secret123'])
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Your account has been deleted.']);

        $this->assertFalse(User::whereKey($this->user->id)->exists());
        $this->assertFalse(Order::whereKey($order->id)->exists());
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->count());
        $this->assertSame(0, MyPlant::where('user_id', $this->user->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $this->user->id)->count());
        $this->assertSame(0, Review::where('user_id', $this->user->id)->count());
        $this->assertSame(0, DB::table('user_blocks')->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertFileDoesNotExist($avatar);

        // the plant's rating no longer counts the deleted review
        $this->assertSame(5.0, (float) $plant->fresh()->rating);
        $this->assertSame(1, (int) $plant->fresh()->counting);

        // nobody else's records were touched
        $this->assertTrue(Order::whereKey($othersOrder->id)->exists());
        $this->assertSame(1, Review::where('user_id', $other->id)->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'customer@example.test', 'password' => 'secret123'])->assertStatus(422);
    }

    public function test_an_order_still_waiting_for_the_shop_goes_with_the_account(): void
    {
        $order = $this->orderFor($this->user, 'pending');

        $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'secret123'])->assertOk();

        $this->assertFalse(Order::whereKey($order->id)->exists());
    }

    public function test_an_order_on_its_way_has_to_be_delivered_first(): void
    {
        foreach (['confirmed', 'preparing', 'inTransit'] as $status) {
            $order = $this->orderFor($this->user, $status);

            $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'secret123'])
                ->assertStatus(422)
                ->assertJson(['success' => false]);

            $this->assertTrue(User::whereKey($this->user->id)->exists());
            $order->delete();
        }
    }

    public function test_a_paid_order_has_to_be_delivered_first(): void
    {
        $order = $this->orderFor($this->user, 'pending', 'paid');

        $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'secret123'])->assertStatus(422);
        $this->assertTrue(User::whereKey($this->user->id)->exists());

        $order->update(['status' => 'delivered']);

        $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'secret123'])->assertOk();
        $this->assertFalse(User::whereKey($this->user->id)->exists());
    }

    public function test_a_driver_settles_with_the_shop_before_leaving(): void
    {
        $driver = $this->person('Dara Sok', 'driver');
        $token = $driver->createToken('ios-app')->plainTextToken;
        $delete = fn () => $this->withToken($token)->deleteJson('/api/user', ['password' => 'secret123']);

        $delivery = $this->deliveryOf($this->orderFrom($this->user), $driver, 'pickedUp');
        $delete()->assertStatus(422)->assertJsonFragment(['success' => false]);

        app(Deliveries::class)->deliver($delivery, $driver, cashCollected: true);
        $delete()->assertStatus(422);

        app(Deliveries::class)->receiveCash($driver, 19.50);
        $delete()->assertOk();

        $this->assertSame([null, 'Dara Sok'], array_values($delivery->fresh()->only('driver_id', 'driver_name')));
    }

    public function test_an_admin_account_is_not_deleted_from_the_app(): void
    {
        $this->user->forceFill(['role' => 'admin'])->save();

        $this->withToken($this->token)->deleteJson('/api/user', ['password' => 'secret123'])
            ->assertForbidden()
            ->assertJson(['success' => false]);

        $this->assertTrue(User::whereKey($this->user->id)->exists());
    }

    private function orderFor(User $user, string $status, string $paymentStatus = 'unpaid'): Order
    {
        return Order::create([
            'user_id' => $user->id,
            'order_number' => 'PF-DEL-'.$user->id.'-'.uniqid(),
            'status' => $status,
            'total' => 19.50,
            'delivery_address' => 'No. 42, St. 271, Phnom Penh',
            'payment_status' => $paymentStatus,
        ]);
    }

    private function catalogPlant(): Plant
    {
        return Plant::create([
            'image' => 'test.png', 'name' => 'Monstera', 'type' => 'Indoor',
            'type_plant' => 'indoorPlant', 'price' => 18, 'description' => 'Test plant.',
        ]);
    }
}
