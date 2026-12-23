<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Plant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Home carousel: what the app is given, and in which order. */
class BannersTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_starts_with_the_four_images_the_app_already_showed(): void
    {
        $banners = $this->getJson('/api/banners')
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonCount(4, 'banners')
            ->json('banners');

        foreach (['photo1.png', 'photo2.png', 'photo3.png', 'photo4.png'] as $index => $image) {
            $this->assertStringEndsWith("/uploads/banners/{$image}", $banners[$index]['image']);
            $this->assertFileExists(public_path("uploads/banners/{$image}"));
            $this->assertNotSame('', $banners[$index]['description']);
            $this->assertNull($banners[$index]['plant_id']);
        }
    }

    public function test_only_active_banners_come_back_in_the_admins_order(): void
    {
        Banner::query()->delete();
        $this->banner('Second', ['sort_order' => 2]);
        $this->banner('Hidden', ['sort_order' => 1, 'is_active' => false]);
        $this->banner('First', ['sort_order' => 1]);

        $this->getJson('/api/banners')
            ->assertOk()
            ->assertJsonCount(2, 'banners')
            ->assertJsonPath('banners.0.description', 'First')
            ->assertJsonPath('banners.1.description', 'Second');
    }

    public function test_an_empty_list_is_a_real_answer(): void
    {
        Banner::query()->update(['is_active' => false]);

        $this->getJson('/api/banners')->assertOk()->assertExactJson(['success' => true, 'banners' => []]);
    }

    public function test_a_banner_can_open_a_plant_and_outlives_it(): void
    {
        $plant = Plant::create([
            'image' => 'test.png', 'name' => 'Monstera', 'type' => 'Indoor',
            'type_plant' => 'indoorPlant', 'price' => 18, 'description' => 'Test plant.',
        ]);
        $banner = $this->banner('Meet the monstera', ['plant_id' => $plant->id]);

        $this->getJson('/api/banners')->assertJsonPath('banners.4.plant_id', $plant->id);

        $plant->delete();

        $this->assertNull($banner->fresh()->plant_id);
        $this->getJson('/api/banners')->assertJsonCount(5, 'banners')->assertJsonPath('banners.4.plant_id', null);
    }

    public function test_a_new_banner_goes_last(): void
    {
        $this->assertSame(5, $this->banner('Newest')->sort_order);
    }

    private function banner(string $description, array $attributes = []): Banner
    {
        return Banner::create($attributes + ['image' => 'photo1.png', 'description' => $description]);
    }
}
