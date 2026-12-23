<?php

namespace Tests\Feature;

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Perks\Pages\CreatePerk;
use App\Filament\Resources\Perks\Pages\EditPerk;
use App\Filament\Resources\Perks\Pages\ListPerks;
use App\Filament\Resources\Plants\Pages\CreatePlant;
use App\Filament\Resources\Plants\Pages\EditPlant;
use App\Filament\Resources\Plants\Pages\ListPlants;
use App\Models\Banner;
use App\Models\Order;
use App\Models\Perk;
use App\Models\Plant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** What the shop owner can manage at /admin, through the real pages. */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('plants')->put('test.png', 'image');
        Storage::fake('banners');

        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret123', 'is_admin' => true]);
        $this->actingAs($this->admin);
    }

    public function test_care_info_is_edited_on_the_plant_form_and_can_be_cleared(): void
    {
        $plant = $this->plant('Monstera');

        Livewire::test(EditPlant::class, ['record' => $plant->id])
            ->fillForm(['watering' => 'daily', 'sunlight' => 'shade', 'care_level' => 'moderate', 'watering_tip' => 'Keep the soil damp.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $plant->refresh();
        $this->assertSame(['daily', 'shade', 'moderate', 'Keep the soil damp.'], [$plant->watering, $plant->sunlight, $plant->care_level, $plant->watering_tip]);

        Livewire::test(EditPlant::class, ['record' => $plant->id])
            ->fillForm(['watering' => null, 'sunlight' => null, 'care_level' => null, 'watering_tip' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        // empty means empty: '' would show the app a blank tip
        $plant->refresh();
        $this->assertSame([null, null, null, null], [$plant->watering, $plant->sunlight, $plant->care_level, $plant->watering_tip]);
    }

    public function test_care_info_only_takes_the_shared_options(): void
    {
        Livewire::test(EditPlant::class, ['record' => $this->plant('Monstera')->id])
            ->fillForm(['watering' => 'whenever', 'watering_tip' => str_repeat('x', 151)])
            ->call('save')
            ->assertHasFormErrors(['watering', 'watering_tip']);
    }

    public function test_plants_without_care_info_can_be_listed(): void
    {
        $empty = $this->plant('Empty');
        $partly = $this->plant('Partly', ['sunlight' => 'full']);
        $done = $this->plant('Done', ['watering' => 'weekly', 'sunlight' => 'full', 'care_level' => 'easy']);

        Livewire::test(ListPlants::class)
            ->assertCanSeeTableRecords([$empty, $partly, $done])
            ->filterTable('missing_care')
            ->assertCanSeeTableRecords([$empty])
            ->assertCanNotSeeTableRecords([$partly, $done]);
    }

    public function test_stock_is_switched_from_the_list_and_the_form(): void
    {
        $plant = $this->plant('Monstera');

        Livewire::test(ListPlants::class)->call('updateTableColumnState', 'in_stock', (string) $plant->id, false);
        $this->assertFalse($plant->fresh()->in_stock);

        Livewire::test(EditPlant::class, ['record' => $plant->id])
            ->assertFormSet(['in_stock' => false])
            ->fillForm(['in_stock' => true])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($plant->fresh()->in_stock);

        Livewire::test(CreatePlant::class)->assertFormSet(['in_stock' => true]);
    }

    public function test_banners_are_added_hidden_and_reordered(): void
    {
        $plant = $this->plant('Monstera');

        Livewire::test(CreateBanner::class)
            ->fillForm(['image' => UploadedFile::fake()->image('New Year.png', 1600, 900), 'description' => 'New Year sale.', 'plant_id' => $plant->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $banner = Banner::where('description', 'New Year sale.')->sole();
        $this->assertStringStartsWith('new-year-', $banner->image);
        Storage::disk('banners')->assertExists($banner->image);
        $this->assertTrue($banner->is_active);
        $this->assertSame(5, $banner->sort_order);

        $others = Banner::whereKeyNot($banner->id)->orderBy('sort_order')->pluck('id')->all();

        Livewire::test(ListBanners::class)
            ->call('reorderTable', array_map('strval', [$banner->id, ...$others]))
            ->call('updateTableColumnState', 'is_active', (string) $others[0], false);

        $this->getJson('/api/banners')
            ->assertJsonCount(4, 'banners')
            ->assertJsonPath('banners.0.description', 'New Year sale.')
            ->assertJsonPath('banners.0.plant_id', $plant->id);
    }

    public function test_a_banner_needs_an_image_and_a_description(): void
    {
        Livewire::test(CreateBanner::class)
            ->call('create')
            ->assertHasFormErrors(['image' => 'required', 'description' => 'required']);
    }

    public function test_perks_are_added_edited_hidden_and_reordered(): void
    {
        Livewire::test(CreatePerk::class)
            ->fillForm(['icon' => 'gift', 'title' => 'Free pot', 'subtitle' => 'With every cactus.'])
            ->call('create')
            ->assertHasNoFormErrors();

        $perk = Perk::where('title', 'Free pot')->sole();
        $this->assertTrue($perk->is_active);
        $this->assertSame(4, $perk->sort_order);

        Livewire::test(EditPerk::class, ['record' => $perk->id])
            ->fillForm(['title_km' => 'ផើងឥតគិតថ្លៃ', 'subtitle_km' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        // empty means empty: the app falls back to English for null
        $this->assertSame(['ផើងឥតគិតថ្លៃ', null], [$perk->refresh()->title_km, $perk->subtitle_km]);

        $others = Perk::whereKeyNot($perk->id)->orderBy('sort_order')->pluck('id')->all();

        Livewire::test(ListPerks::class)
            ->call('reorderTable', array_map('strval', [$perk->id, ...$others]))
            ->call('updateTableColumnState', 'is_active', (string) $others[0], false);

        $this->assertSame(['Free pot', 'Five free coupons', 'Free delivery'], $this->getJson('/api/perks')->json('perks.*.title'));
    }

    public function test_a_perk_needs_english_text_and_an_icon_from_the_list(): void
    {
        Livewire::test(CreatePerk::class)
            ->fillForm(['icon' => 'dragon', 'title_km' => 'ផើងឥតគិតថ្លៃ'])
            ->call('create')
            ->assertHasFormErrors(['icon', 'title' => 'required', 'subtitle' => 'required']);
    }

    public function test_the_orders_menu_item_counts_pending_orders(): void
    {
        $this->assertNull(OrderResource::getNavigationBadge());

        foreach (['pending', 'pending', 'confirmed', 'delivered', 'cancelled'] as $index => $status) {
            Order::create([
                'user_id' => $this->admin->id, 'order_number' => "PF-{$index}", 'status' => $status,
                'total' => 10, 'delivery_address' => 'Phnom Penh',
            ]);
        }

        $this->assertSame('2', OrderResource::getNavigationBadge());
    }

    private function plant(string $name, array $attributes = []): Plant
    {
        return Plant::create($attributes + [
            'image' => 'test.png', 'name' => $name, 'type' => 'Indoor Plant',
            'type_plant' => 'indoorPlant', 'price' => 18, 'description' => 'Test plant.',
        ]);
    }
}
