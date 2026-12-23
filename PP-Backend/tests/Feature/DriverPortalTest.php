<?php

namespace Tests\Feature;

use App\Filament\Driver\Pages\AvailableDeliveries;
use App\Filament\Driver\Pages\DeliveryHistory;
use App\Filament\Driver\Pages\Home;
use App\Filament\Driver\Resources\Deliveries\Pages\ListDeliveries;
use App\Filament\Driver\Resources\Deliveries\Pages\ViewDelivery;
use App\Filament\Driver\TabBar;
use App\Filament\Driver\Widgets\DeliveryStats;
use App\Models\Delivery;
use App\Models\User;
use App\Services\Deliveries;
use App\Services\DeliveryException;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\MakesDeliveries;
use Tests\TestCase;

class DriverPortalTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    // only for the driver who accepted, and only until they've finished
    private const PRIVATE_DETAILS = ['Sopheap', '012 345 678', '012345678', 'Boeng Tumpun', '11.5449', 'Blue gate'];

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

        Filament::setCurrentPanel('driver');
        $this->actingAs($this->dara, 'driver');
    }

    // MARK: - Available

    public function test_available_deliveries_do_not_say_who_they_are_for(): void
    {
        $order = $this->orderFrom($this->customer);
        $this->deliveryOf($order);

        $page = Livewire::test(AvailableDeliveries::class)
            ->assertSee($order->order_number)
            ->assertSee('Collect $19.50 in cash');

        $this->assertShowsNothingPrivate($page->html());
        $this->assertShowsNothingPrivate($this->get('/driver')->assertOk()->content());
        $this->assertShowsNothingPrivate($this->get('/driver/available')->assertOk()->content());
    }

    public function test_accepting_opens_the_delivery(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer));

        Livewire::test(AvailableDeliveries::class)
            ->callAction(TestAction::make('accept')->table($delivery))
            ->assertNotified("It's yours")
            ->assertRedirect("/driver/deliveries/{$delivery->id}");

        $this->assertSame($this->dara->id, $delivery->fresh()->driver_id);
    }

    public function test_accepting_a_moment_too_late_says_so(): void
    {
        $taken = $this->deliveryOf($this->orderFrom($this->customer));
        $withdrawn = $this->deliveryOf($this->orderFrom($this->customer));

        $page = Livewire::test(AvailableDeliveries::class);
        $this->deliveries->accept($taken, $this->maly);
        $this->deliveries->withdraw($withdrawn);

        $page->callAction(TestAction::make('accept')->table($taken))
            ->assertNotified('Another driver has already taken this delivery.')
            ->assertNoRedirect();
        $page->callAction(TestAction::make('accept')->table($withdrawn))
            ->assertNotified('The shop has withdrawn this delivery.')
            ->assertNoRedirect();

        $this->assertSame($this->maly->id, $taken->fresh()->driver_id);
    }

    public function test_not_now_hides_a_delivery_from_this_driver_only(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer));

        Livewire::test(AvailableDeliveries::class)
            ->assertActionHidden('showHidden')
            ->callAction(TestAction::make('notNow')->table($delivery))
            ->assertCanNotSeeTableRecords([$delivery])
            ->callAction('showHidden')
            ->assertCanSeeTableRecords([$delivery]);

        $this->assertSame('ready', $delivery->fresh()->status);
    }

    // MARK: - The delivery

    public function test_the_driver_sees_everything_they_need(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara);

        $this->get("/driver/deliveries/{$delivery->id}")->assertOk()
            ->assertSee(['Sopheap Kim', 'No. 42, St. 271, Boeng Tumpun', 'Blue gate', 'Call 012 345 678', 'Collect $19.50 in cash'])
            ->assertSee('tel:012345678', false)
            ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination=11.5449%2C104.8922', false)
            ->assertSee('https://maps.apple.com/?daddr=11.5449%2C104.8922', false)
            ->assertSee('marker=11.5449%2C104.8922', false);
    }

    public function test_without_an_exact_location_directions_go_to_the_address(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer, ['latitude' => null, 'longitude' => null]), $this->dara);

        $this->get("/driver/deliveries/{$delivery->id}")->assertOk()
            ->assertSee('destination=No.%2042%2C%20St.%20271%2C%20Boeng%20Tumpun', false)
            ->assertSee("There's no exact location for this address.", false)
            ->assertDontSee('openstreetmap');
    }

    public function test_a_driver_cannot_open_another_drivers_delivery(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->maly);

        $response = $this->get("/driver/deliveries/{$delivery->id}")->assertRedirect('/driver/deliveries');
        $this->assertShowsNothingPrivate($response->content());

        $this->assertShowsNothingPrivate(Livewire::test(ListDeliveries::class)->assertCanNotSeeTableRecords([$delivery])->html());
    }

    public function test_customer_details_are_gone_once_the_delivery_is_finished(): void
    {
        $delivered = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $failed = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $this->deliveries->deliver($delivered, $this->dara, cashCollected: true);
        $this->deliveries->fail($failed, $this->dara, "The customer didn't answer");

        foreach ([$delivered, $failed] as $delivery) {
            $this->get("/driver/deliveries/{$delivery->id}")->assertRedirect('/driver/deliveries');
        }

        $history = Livewire::test(DeliveryHistory::class)
            ->assertCanSeeTableRecords([$delivered, $failed])
            ->assertSee('$19.50 to hand in')
            ->assertSee("The customer didn't answer");
        $this->assertShowsNothingPrivate($history->html());
    }

    public function test_an_open_page_closes_when_the_shop_picks_another_driver(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara);
        $page = Livewire::test(ViewDelivery::class, ['record' => $delivery->id])->assertSee('Sopheap Kim');

        $this->deliveries->assign($delivery, $this->maly);

        $page->call('$refresh')
            ->assertNotified('This delivery is no longer yours')
            ->assertRedirect('/driver/deliveries');
        $this->assertShowsNothingPrivate(json_encode($page->effects));
    }

    // MARK: - The steps

    public function test_a_delivery_from_pick_up_to_the_door(): void
    {
        Storage::fake(Delivery::PHOTO_DISK);
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara);

        $page = Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
            ->assertDontSee('Delivered')
            ->callAction($this->step('pickUp'))
            ->assertHasNoActionErrors()
            ->assertDontSee('Picked up')
            ->assertSee('Delivered');
        $this->assertSame('inTransit', $delivery->order->fresh()->status);

        // the cash first
        $page->callAction($this->step('deliver'), ['cash' => false])
            ->assertHasActionErrors(['cash' => 'accepted']);
        $this->assertSame('pickedUp', $delivery->fresh()->status);

        $page->fillForm(['cash' => true, 'photo' => $this->phonePhoto()])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertRedirect('/driver/deliveries');

        $delivery->refresh();
        $this->assertSame(['delivered', 19.50], [$delivery->status, $delivery->cash_collected]);
        $this->assertSame('paid', $delivery->order->fresh()->payment_status);

        // the picture stays, turned upright, without the spot where it was taken
        $photo = Storage::disk(Delivery::PHOTO_DISK)->path($delivery->photo);
        $this->assertSame([30, 40], array_slice(getimagesize($photo), 0, 2));
        $this->assertArrayNotHasKey('GPS', exif_read_data($photo, null, true));
    }

    public function test_a_paid_order_asks_for_no_cash(): void
    {
        $order = $this->orderFrom($this->customer, ['payment_method' => 'khqr', 'payment_status' => 'paid', 'paid_at' => now()]);
        $delivery = $this->deliveryOf($order, $this->dara, 'pickedUp');

        Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
            ->assertSee('Already paid, nothing to collect')
            ->mountAction($this->step('deliver'))
            ->assertDontSee('in cash')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(['delivered', null], array_values($delivery->fresh()->only('status', 'cash_collected')));
    }

    public function test_a_photo_is_not_kept_when_the_delivery_is_refused(): void
    {
        Storage::fake(Delivery::PHOTO_DISK);
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');

        // paid online while the driver was filling in the form
        $page = Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
            ->mountAction($this->step('deliver'))
            ->fillForm(['cash' => true, 'photo' => $this->phonePhoto()]);
        $this->mock(Deliveries::class)->shouldReceive('deliver')->andThrow(new DeliveryException('Refused.'));

        $page->callMountedAction()->assertNotified('Refused.');

        $this->assertSame([], Storage::disk(Delivery::PHOTO_DISK)->files('deliveries'));
        $this->assertSame('pickedUp', $delivery->fresh()->status);
    }

    public function test_the_shop_hears_why_it_could_not_be_delivered(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');

        Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
            ->callAction($this->step('fail'), ['reason' => null])
            ->assertHasActionErrors(['reason' => 'required'])
            ->fillForm(['reason' => 'Something else'])
            ->callMountedAction()
            ->assertHasActionErrors(['details' => 'required'])
            ->fillForm(['details' => 'The road was flooded'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertRedirect('/driver/history');

        $this->assertSame(['failed', 'The road was flooded'], array_values($delivery->fresh()->only('status', 'failure_reason')));
    }

    // MARK: - Home

    public function test_home_counts_only_this_drivers_work(): void
    {
        foreach ([$this->dara, $this->maly, $this->maly] as $driver) {
            $delivery = $this->deliveryOf($this->orderFrom($this->customer), $driver, 'pickedUp');
            $this->travel(12)->minutes();
            $this->deliveries->deliver($delivery, $driver, cashCollected: true);
        }
        $this->deliveryOf($this->orderFrom($this->customer), $this->dara);
        $this->deliveryOf($this->orderFrom($this->customer));

        Livewire::test(Home::class)->assertOk();
        Livewire::test(DeliveryStats::class)->assertSeeTextInOrder([
            'Available', '1', 'My deliveries', '1', 'Delivered today', '1', 'This month', '1',
            'Average time', '12 min', 'Cash to hand in', '$19.50',
        ]);
        Livewire::test(TabBar::class)->assertSeeTextInOrder(['Home', '1', 'Available', '1', 'My deliveries', 'History']);
    }

    // MARK: - Helpers

    private function step(string $name): TestAction
    {
        return TestAction::make($name)->schemaComponent(schema: 'infolist');
    }

    private function assertShowsNothingPrivate(string $html): void
    {
        foreach (self::PRIVATE_DETAILS as $detail) {
            $this->assertStringNotContainsString($detail, $html);
        }
    }

    /** As a phone saves it: 40 × 30 on its side, with a note to turn it and the place it was taken. */
    private function phonePhoto(): UploadedFile
    {
        $jpeg = UploadedFile::fake()->image('photo.jpg', 40, 30)->get();

        $entry = fn (int $tag, int $type, int $count, string $value) => pack('nnN', $tag, $type, $count).$value;
        $degrees = fn (int ...$parts) => implode('', array_map(fn (int $part) => pack('NN', $part, 1), $parts));
        $exif = "Exif\0\0MM\0\x2a".pack('N', 8)
            .pack('n', 2).$entry(0x0112, 3, 1, pack('nn', 6, 0)).$entry(0x8825, 4, 1, pack('N', 38)).pack('N', 0)
            .pack('n', 4)
            .$entry(1, 2, 2, "N\0\0\0").$entry(2, 5, 3, pack('N', 92))
            .$entry(3, 2, 2, "E\0\0\0").$entry(4, 5, 3, pack('N', 116))
            .pack('N', 0)
            .$degrees(11, 32, 41).$degrees(104, 53, 31);

        $photo = UploadedFile::fake()->createWithContent(
            'photo.jpg',
            substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2),
        );
        $this->assertArrayHasKey('GPS', exif_read_data($photo->getRealPath(), null, true));

        return $photo;
    }
}
