<?php

namespace Tests\Feature;

use App\Jobs\SendOrderPush;
use App\Models\AppNotification;
use App\Models\Order;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\Deliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class OrderPushTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private string $signIn;
    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $privateKey);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        Storage::fake('local')->put('AuthKey_TESTKEY123.p8', $privateKey);
        config(['services.apns' => ['key_id' => 'TESTKEY123', 'team_id' => 'TESTTEAM12', 'bundle_id' => 'test.shop']]);

        $this->customer = $this->createUser('customer');
        $this->signIn   = $this->customer->createToken('ios-app')->plainTextToken;
    }

    public function test_a_phone_registers_once_and_keeps_its_token_and_language_current(): void
    {
        $this->putJson('/api/push_device', $this->phone('a'))->assertUnauthorized();
        $this->assertSame(0, PushDevice::count());

        $this->register($this->signIn, 'a')->assertOk()->assertJson(['success' => true]);
        $this->register($this->signIn, 'a', ['language' => 'km'])->assertOk();
        $this->register($this->signIn, 'b', ['language' => 'km', 'environment' => 'production'])->assertOk();

        $device = PushDevice::sole();
        $this->assertSame($this->customer->id, $device->user_id);
        $this->assertSame(str_repeat('b', 64), $device->token);
        $this->assertSame('km', $device->language);
        $this->assertSame('production', $device->environment);
    }

    public function test_only_a_real_token_environment_and_language_are_accepted(): void
    {
        foreach ([['token' => 'not-a-token'], ['token' => str_repeat('a', 201)], ['environment' => 'test'], ['language' => 'fr'], ['language' => null]] as $wrong) {
            $this->register($this->signIn, 'a', $wrong)->assertStatus(422);
        }

        $this->assertSame(0, PushDevice::count());
    }

    public function test_a_phone_that_changes_hands_only_gets_the_new_owners_news(): void
    {
        $this->appleAnswers(200);
        $nextOwner = $this->createUser('next');

        $this->register($this->signIn, 'a');
        $this->register($nextOwner->createToken('ios-app')->plainTextToken, 'a')->assertOk();

        $this->order($this->customer);
        $this->assertSame([], $this->pushes());

        $this->order($nextOwner);
        $this->assertCount(1, $this->pushes());
    }

    public function test_turning_notifications_off_or_signing_out_forgets_only_that_phone(): void
    {
        $tablet = $this->customer->createToken('ios-app')->plainTextToken;
        $this->register($this->signIn, 'a');
        $this->register($tablet, 'b');

        $this->as($this->signIn)->deleteJson('/api/push_device')->assertOk();
        $this->assertSame([str_repeat('b', 64)], PushDevice::pluck('token')->all());

        $this->as($tablet)->postJson('/api/logout')->assertOk();
        $this->assertSame(0, PushDevice::count());
    }

    public function test_a_new_password_silences_the_other_phones(): void
    {
        config(['auth.otp_placeholder' => '123456']);
        $lostPhone = $this->customer->createToken('ios-app')->plainTextToken;
        $this->register($this->signIn, 'a');
        $this->register($lostPhone, 'b');

        $this->as($this->signIn)->postJson('/api/change_password_code')->assertOk();
        $this->as($this->signIn)->postJson('/api/change_password', ['code' => '123456', 'password' => 'new-secret'])->assertOk();

        $this->assertSame([str_repeat('a', 64)], PushDevice::pluck('token')->all());
    }

    public function test_deleting_the_account_forgets_its_phones(): void
    {
        $this->register($this->signIn, 'a');

        $this->as($this->signIn)->deleteJson('/api/user', ['password' => 'secret'])->assertOk();

        $this->assertSame(0, PushDevice::count());
    }

    public function test_a_phone_whose_sign_in_ran_out_stays_quiet(): void
    {
        $this->appleAnswers(200);
        $this->register($this->signIn, 'a');

        $this->travel(29)->days();
        $order = $this->order($this->customer);
        $this->assertCount(1, $this->pushes());

        $this->travel(2)->days();
        $order->update(['status' => 'confirmed']);
        $this->assertCount(1, $this->pushes());
    }

    public function test_every_order_notification_is_pushed_once_to_each_phone(): void
    {
        $this->appleAnswers(200);
        $this->register($this->signIn, 'a');
        $this->register($this->customer->createToken('ios-app')->plainTextToken, 'b');
        $this->register($this->createUser('stranger')->createToken('ios-app')->plainTextToken, 'c');

        $first = $this->order($this->customer);
        $first->update(['status' => 'confirmed']);
        $first->update(['status' => 'preparing']);
        $first->update(['status' => 'inTransit']);
        $first->update(['status' => 'delivered', 'payment_status' => 'paid']);
        $this->order($this->customer)->update(['status' => 'rejected']);
        $this->order($this->customer)->update(['status' => 'cancelled']);

        $news = AppNotification::orderBy('id')->get();
        $this->assertSame([
            'orderPlaced', 'orderConfirmed', 'orderOnTheWay', 'paymentReceived', 'orderDelivered',
            'orderPlaced', 'orderRejected', 'orderPlaced', 'orderCancelled',
        ], $news->pluck('type')->all());

        // what the app lists and what the lock screen shows are the same words
        $expected = $news->flatMap(fn ($item) => array_map(
            fn (string $phone) => [$phone, "notification-{$item->id}", $item->title, $item->message, $item->type], ['a', 'b']
        ))->all();

        $this->assertSame($expected, array_map(fn (Request $push) => [
            substr($push->url(), -1),
            $push->header('apns-collapse-id')[0],
            $push['aps']['alert']['title'],
            $push['aps']['alert']['body'],
            $push['type'],
        ], $this->pushes()));
    }

    public function test_a_drivers_steps_reach_the_customer(): void
    {
        $this->appleAnswers(200);
        $driver = $this->createUser('driver', ['role' => 'driver']);
        $order  = $this->order($this->customer);
        $order->update(['status' => 'confirmed']);
        $this->register($this->signIn, 'a');

        $deliveries = app(Deliveries::class);
        $delivery   = $deliveries->markReady($order);
        $deliveries->accept($delivery, $driver);
        $this->assertSame([], $this->pushes());

        $deliveries->pickUp($delivery->refresh(), $driver);
        $deliveries->deliver($delivery->refresh(), $driver, cashCollected: true);

        $this->assertSame(['orderOnTheWay', 'paymentReceived', 'orderDelivered'], array_map(fn (Request $push) => $push['type'], $this->pushes()));
    }

    public function test_the_push_uses_the_phones_language(): void
    {
        $this->appleAnswers(200);
        $this->register($this->signIn, 'a', ['language' => 'km']);

        $order = $this->order($this->customer);
        foreach ([['status' => 'confirmed'], ['status' => 'inTransit'], ['status' => 'delivered'], ['payment_status' => 'paid'], ['status' => 'rejected'], ['status' => 'cancelled']] as $change) {
            $order->update($change);
        }

        $pushes = $this->pushes();
        $this->assertCount(7, $pushes);
        $this->assertStringContainsString("#{$order->order_number} ", $pushes[0]['aps']['alert']['body']);

        foreach ($pushes as $push) {
            foreach ($push['aps']['alert'] as $text) {
                $this->assertMatchesRegularExpression('/\p{Khmer}/u', $text);
                $this->assertDoesNotMatchRegularExpression('/[a-z:]/', $text, "Not fully translated in lang/km.json: {$text}");
            }
        }

        // the app does its own translating and needs the English
        $this->assertSame('Order Placed', AppNotification::orderBy('id')->first()->title);
        $this->assertSame("Your order #{$order->order_number} is pending confirmation.", AppNotification::orderBy('id')->first()->message);
    }

    public function test_the_request_is_what_apple_asks_for(): void
    {
        $this->appleAnswers(200);
        $this->register($this->signIn, 'a');
        $this->register($this->customer->createToken('ios-app')->plainTextToken, 'b', ['environment' => 'production']);

        $order = $this->order($this->customer);
        [$test, $live] = $this->pushes();

        $this->assertSame('POST', $test->method());
        $this->assertSame('https://api.sandbox.push.apple.com/3/device/'.str_repeat('a', 64), $test->url());
        $this->assertSame('https://api.push.apple.com/3/device/'.str_repeat('b', 64), $live->url());
        $this->assertSame('2.0', $test->toPsrRequest()->getProtocolVersion());

        $this->assertSame(['test.shop'], $test->header('apns-topic'));
        $this->assertSame(['alert'], $test->header('apns-push-type'));
        $this->assertSame(['10'], $test->header('apns-priority'));
        $this->assertEqualsWithDelta(now()->addDay()->timestamp, (int) $test->header('apns-expiration')[0], 5);
        $this->assertSame('default', $test['aps']['sound']);
        $this->assertSame($order->order_number, $test['aps']['thread-id']);
        $this->assertSame($order->order_number, $test['order_number']);

        // Apple refuses a server that signs a new token for every push
        [$bearer] = $test->header('authorization');
        $this->assertSame([$bearer], $live->header('authorization'));
        $this->assertStringStartsWith('bearer ', $bearer);

        [$header, $claims, $signature] = explode('.', substr($bearer, 7));
        $this->assertSame(['alg' => 'ES256', 'kid' => 'TESTKEY123'], json_decode($this->decode($header), true));
        $this->assertSame('TESTTEAM12', json_decode($this->decode($claims), true)['iss']);
        $this->assertEqualsWithDelta(time(), json_decode($this->decode($claims), true)['iat'], 5);
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $this->der($this->decode($signature)), $this->publicKey, OPENSSL_ALGO_SHA256));

        $this->travel(46)->minutes();
        $order->update(['status' => 'confirmed']);
        $this->assertNotSame([$bearer], $this->pushes()[2]->header('authorization'));
    }

    public function test_nothing_is_queued_without_a_key_or_a_phone(): void
    {
        Queue::fake();
        $this->order($this->customer);

        $this->register($this->signIn, 'a');
        config(['services.apns.key_id' => null]);
        $this->order($this->customer);

        Queue::assertNothingPushed();
        $this->assertSame(2, AppNotification::count());
    }

    public function test_a_change_that_is_rolled_back_sends_nothing(): void
    {
        $this->appleAnswers(200);
        $this->register($this->signIn, 'a');

        try {
            DB::transaction(function () {
                $this->order($this->customer);
                $this->assertSame([], $this->pushes());

                throw new RuntimeException('something else went wrong');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Order::count());
        $this->assertSame([], $this->pushes());
    }

    #[DataProvider('deadTokens')]
    public function test_a_token_apple_no_longer_accepts_is_forgotten(int $status, string $reason): void
    {
        $this->appleAnswers($status, $reason);
        $this->register($this->signIn, 'a');

        $order = $this->order($this->customer);
        $this->assertSame(0, PushDevice::count());

        $order->update(['status' => 'confirmed']);
        $this->assertCount(1, $this->pushes());
    }

    public static function deadTokens(): array
    {
        return [[410, 'Unregistered'], [410, 'ExpiredToken'], [400, 'BadDeviceToken'], [400, 'DeviceTokenNotForTopic']];
    }

    public function test_trouble_at_apple_leaves_the_order_alone_and_is_tried_again(): void
    {
        $this->appleAnswers(503, 'ServiceUnavailable');
        $this->register($this->signIn, 'a');

        $order = $this->order($this->customer);
        $this->assertTrue($order->exists);
        $this->assertSame(1, AppNotification::count());
        $this->assertSame(1, PushDevice::count());

        // on a real queue the same push is put back for a quarter of an hour, and sent once
        Queue::fake();
        $order->update(['status' => 'confirmed']);
        $job = Queue::pushed(SendOrderPush::class)->sole();
        $this->assertSame([3, 900], [$job->tries, $job->backoff]);
    }

    public function test_a_wrong_key_is_logged_and_a_corrected_one_is_used_at_once(): void
    {
        Log::spy();
        $this->appleAnswers(403, 'InvalidProviderToken');
        $this->register($this->signIn, 'a');
        $order = $this->order($this->customer);

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $line) => str_contains($line, 'InvalidProviderToken') && str_contains($line, 'APNS_KEY_ID'));
        $this->assertSame(1, PushDevice::count());

        $this->travel(1)->minutes();
        $order->update(['status' => 'confirmed']);
        [$first, $second] = $this->pushes();
        $this->assertNotSame($first->header('authorization'), $second->header('authorization'));
    }

    public function test_a_missing_key_file_never_gets_in_the_way_of_an_order(): void
    {
        $this->register($this->signIn, 'a');
        Storage::disk('local')->delete('AuthKey_TESTKEY123.p8');

        $this->assertTrue($this->order($this->customer)->exists);
        $this->assertSame([], $this->pushes());
    }

    public function test_news_that_waited_too_long_or_was_deleted_is_dropped(): void
    {
        $this->appleAnswers(200);
        $this->register($this->signIn, 'a');
        $order  = Order::withoutEvents(fn () => $this->order($this->customer));
        $news   = fn () => AppNotification::create(['user_id' => $this->customer->id, 'title' => 'Order Placed', 'message' => '…', 'type' => 'orderPlaced']);
        $config = ['queue.default' => 'database'];

        config($config);
        SendOrderPush::dispatch(PushDevice::sole(), $news(), 'Late', $order->order_number);
        $this->travel(25)->hours();
        SendOrderPush::dispatch(PushDevice::sole(), $deleted = $news(), 'Deleted', $order->order_number);
        SendOrderPush::dispatch(PushDevice::sole(), $news(), 'Fresh', $order->order_number);
        $deleted->delete();

        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame(['Fresh'], array_map(fn (Request $push) => $push['aps']['alert']['body'], $this->pushes()));
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    private function createUser(string $name, array $fields = []): User
    {
        return User::forceCreate($fields + ['name' => ucfirst($name), 'email' => "{$name}@example.test", 'password' => 'secret']);
    }

    private function order(User $customer): Order
    {
        static $number = 10000000;

        return Order::create([
            'user_id' => $customer->id, 'order_number' => 'PF-'.++$number, 'status' => 'pending', 'total' => 12.5,
            'payment_method' => 'cod', 'delivery_address' => 'Phnom Penh', 'contact_phone' => '012345678',
        ]);
    }

    private function phone(string $token, array $changes = []): array
    {
        return $changes + ['token' => str_repeat($token, 64), 'environment' => 'sandbox', 'language' => 'en'];
    }

    private function register(string $signIn, string $token, array $changes = []): TestResponse
    {
        return $this->as($signIn)->putJson('/api/push_device', $this->phone($token, $changes));
    }

    private function as(string $signIn): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($signIn);
    }

    private function appleAnswers(int $status, ?string $reason = null): void
    {
        Http::fake(['*.push.apple.com/3/device/*' => Http::response($reason ? ['reason' => $reason] : '', $status)]);
    }

    /** @return Request[] */
    private function pushes(): array
    {
        return Http::recorded()->map(fn (array $exchange) => $exchange[0])->values()->all();
    }

    private function decode(string $base64Url): string
    {
        return base64_decode(strtr($base64Url, '-_', '+/'));
    }

    /** The signature the way OpenSSL checks it: two DER integers. */
    private function der(string $joined): string
    {
        $integers = array_map(function (string $number) {
            $number = ltrim($number, "\0");
            $number = ord($number[0]) > 127 ? "\0".$number : $number;

            return "\x02".chr(strlen($number)).$number;
        }, str_split($joined, 32));

        return "\x30".chr(strlen(implode($integers))).implode($integers);
    }
}
