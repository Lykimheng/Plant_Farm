<?php

namespace Tests\Feature;

use App\Filament\Resources\Deliveries\DeliveryResource;
use App\Filament\Resources\Deliveries\Pages\ListDeliveries;
use App\Filament\Resources\Deliveries\Widgets\DriverTotals;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Delivery;
use App\Models\User;
use App\Services\Deliveries;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\MakesDeliveries;
use Tests\TestCase;

class AdminDeliveriesTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    private Deliveries $deliveries;
    private User $admin;
    private User $customer;
    private User $dara;
    private User $maly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deliveries = app(Deliveries::class);
        $this->admin = $this->person('Shop Admin', 'admin');
        $this->customer = $this->person('Sopheap Kim');
        $this->dara = $this->person('Dara Sok', 'driver');
        $this->maly = $this->person('Maly Chan', 'driver');

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);
    }

    // MARK: - The order page

    public function test_an_order_is_offered_to_every_driver_or_given_to_one(): void
    {
        $offered = $this->orderFrom($this->customer);
        $given = $this->orderFrom($this->customer);

        Livewire::test(EditOrder::class, ['record' => $offered->id])
            ->callAction('sendOut', ['driver_id' => null])
            ->assertNotified('Waiting for a driver to accept it')
            ->assertActionHidden('sendOut')
            ->assertActionVisible('withdraw');
        Livewire::test(EditOrder::class, ['record' => $given->id])
            ->callAction('sendOut', ['driver_id' => $this->dara->id])
            ->assertNotified('Given to the driver')
            ->assertActionHidden('withdraw');

        $this->assertSame(['ready', null], array_values($offered->fresh()->delivery->only('status', 'driver_id')));
        $this->assertSame(['accepted', $this->dara->id], array_values($given->fresh()->delivery->only('status', 'driver_id')));
    }

    public function test_a_pending_order_has_to_be_confirmed_first(): void
    {
        $order = $this->orderFrom($this->customer, ['status' => 'pending']);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->assertActionHidden('sendOut')
            ->fillForm(['status' => 'confirmed'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertActionVisible('sendOut');
    }

    public function test_the_driver_is_warned_about_an_order_that_was_never_paid_online(): void
    {
        $order = $this->orderFrom($this->customer, ['payment_method' => 'khqr']);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->mountAction('sendOut')
            ->assertMountedActionModalSee("The customer chose to pay online but hasn't yet. If you send it out now, the driver collects $19.50 in cash.");
    }

    public function test_the_order_page_shows_who_delivered_it_and_when(): void
    {
        Storage::fake(Delivery::PHOTO_DISK);
        Storage::disk(Delivery::PHOTO_DISK)->put('deliveries/door.jpg', 'picture');
        $this->travelTo('2026-12-23 05:30:00');

        $order = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($order, $this->dara, 'pickedUp');
        $this->travel(34)->minutes();
        $this->deliveries->deliver($delivery, $this->dara, cashCollected: true, photo: 'deliveries/door.jpg');

        // half past noon in Phnom Penh
        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->assertSee(['012 345 678', 'Blue gate', 'Dara Sok', 'Dec 23, 12:30 PM', 'Dec 23, 1:04 PM', '34 min', '$19.50', 'Still with the driver'])
            ->assertSeeHtml('deliveries/door.jpg');
    }

    public function test_an_order_page_left_open_does_not_undo_what_the_driver_did(): void
    {
        $order = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($order, $this->dara);
        $page = Livewire::test(EditOrder::class, ['record' => $order->id])->assertSchemaStateSet(['status' => 'confirmed']);

        $this->deliveries->pickUp($delivery, $this->dara);

        $page->call('save')->assertNotified('This order has moved on')->assertSchemaStateSet(['status' => 'inTransit']);
        $this->assertSame('inTransit', $order->fresh()->status);
    }

    public function test_the_status_of_an_order_on_the_road_belongs_to_its_delivery(): void
    {
        $order = $this->orderFrom($this->customer);
        $delivery = $this->deliveryOf($order, $this->dara);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['status' => 'delivered'])
            ->call('save')
            ->assertHasFormErrors(['status']);
        $this->assertSame('confirmed', $order->fresh()->status);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['status' => 'cancelled'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(['cancelled', 'failed'], [$order->fresh()->status, $delivery->fresh()->status]);
    }

    public function test_the_shop_can_mark_an_order_as_delivered(): void
    {
        $order = $this->orderFrom($this->customer);
        $this->deliveryOf($order, $this->dara, 'pickedUp');

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->callAction('markDelivered', ['cash' => false])
            ->assertHasActionErrors(['cash'])
            ->fillForm(['cash' => true])
            ->callMountedAction()
            ->assertNotified('Marked as delivered')
            ->assertSchemaStateSet(['status' => 'delivered']);

        $this->assertSame(['delivered', 'paid'], [$order->fresh()->status, $order->fresh()->payment_status]);
    }

    // MARK: - The deliveries list

    public function test_a_failed_delivery_waits_for_the_shop_and_can_be_sent_out_again(): void
    {
        $failed = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $waiting = $this->deliveryOf($this->orderFrom($this->customer));
        $onTheWay = $this->deliveryOf($this->orderFrom($this->customer), $this->maly);
        $this->assertNull(DeliveryResource::getNavigationBadge());

        $this->deliveries->fail($failed, $this->dara, "I couldn't find the address");
        $this->assertSame('1', DeliveryResource::getNavigationBadge());

        $list = Livewire::test(ListDeliveries::class)->assertCanSeeTableRecords([$failed, $waiting, $onTheWay]);
        $list->set('activeTab', 'ready')->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$failed, $onTheWay]);
        $list->set('activeTab', 'inProgress')->assertCanSeeTableRecords([$onTheWay])->assertCanNotSeeTableRecords([$failed, $waiting]);
        $list->set('activeTab', 'failed')->assertCanSeeTableRecords([$failed])->assertCanNotSeeTableRecords([$waiting, $onTheWay])
            ->assertSee("I couldn't find the address")
            ->callAction(TestAction::make('assign')->table($failed), ['driver_id' => $this->maly->id])
            ->assertNotified('Given to the driver')
            ->assertCanNotSeeTableRecords([$failed]);

        $this->assertSame(['accepted', $this->maly->id], array_values($failed->fresh()->only('status', 'driver_id')));
        $this->assertNull(DeliveryResource::getNavigationBadge());
    }

    public function test_deliveries_can_be_found_by_order_customer_and_driver(): void
    {
        $vanna = $this->person('Vanna Prak');
        $first = $this->deliveryOf($this->orderFrom($this->customer), $this->dara);
        $second = $this->deliveryOf($this->orderFrom($vanna), $this->maly);

        foreach (['Sopheap', $first->order->order_number, 'Dara'] as $search) {
            Livewire::test(ListDeliveries::class)->searchTable($search)
                ->assertCanSeeTableRecords([$first])
                ->assertCanNotSeeTableRecords([$second]);
        }
    }

    public function test_the_totals_say_how_much_cash_each_driver_holds(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $this->deliveries->deliver($delivery, $this->dara, cashCollected: true);

        Livewire::test(DriverTotals::class)
            ->assertTableColumnStateSet('delivered_today', 1, $this->dara)
            ->assertTableColumnStateSet('cash_to_hand_in', 19.50, $this->dara)
            ->assertTableColumnStateSet('cash_to_hand_in', 0.0, $this->maly)
            ->assertActionHidden(TestAction::make('receiveCash')->table($this->maly))
            ->mountAction(TestAction::make('receiveCash')->table($this->dara))
            ->assertMountedActionModalSee('Did Dara Sok hand in $19.50?')
            ->callMountedAction()
            ->assertNotified('Cash received');

        $this->assertNotNull($delivery->fresh()->cash_handed_in_at);
    }

    public function test_the_orders_list_shows_the_delivery(): void
    {
        $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');
        $this->orderFrom($this->customer);

        Livewire::test(ListOrders::class)->assertOk()->assertSee(['On the way', 'Dara Sok']);
    }

    // MARK: - Accounts

    public function test_the_admin_creates_a_driver_who_can_sign_in(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Rith Noun', 'email' => 'rith@example.test', 'password' => 'secret123', 'role' => 'driver'])
            ->call('create')
            ->assertHasNoFormErrors();

        $driver = User::where('email', 'rith@example.test')->sole();
        $this->assertTrue($driver->isDriver());

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($driver, 'driver')->get('/driver')->assertOk();
    }

    public function test_a_driver_with_a_delivery_or_cash_in_hand_stays_a_driver(): void
    {
        $delivery = $this->deliveryOf($this->orderFrom($this->customer), $this->dara, 'pickedUp');

        $page = Livewire::test(EditUser::class, ['record' => $this->dara->id])
            ->fillForm(['role' => 'customer'])
            ->call('save')
            ->assertHasFormErrors(['role']);
        $page->callAction(DeleteAction::class);
        $this->assertTrue($this->dara->fresh()->isDriver());

        $this->deliveries->deliver($delivery, $this->dara, cashCollected: true);
        Livewire::test(EditUser::class, ['record' => $this->dara->id])->callAction(DeleteAction::class);
        $this->assertNotNull($this->dara->fresh());

        $this->deliveries->receiveCash($this->dara, 19.50);
        Livewire::test(EditUser::class, ['record' => $this->dara->id])->callAction(DeleteAction::class);
        $this->assertNull($this->dara->fresh());
        $this->assertSame('Dara Sok', $delivery->fresh()->driverFullName());
    }

    public function test_an_admin_cannot_lock_themselves_out(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->admin->id])
            ->assertFormFieldDisabled('role')
            ->fillForm(['role' => 'customer'])
            ->call('save');

        $this->assertTrue($this->admin->fresh()->isAdmin());
    }
}
