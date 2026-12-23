<?php

namespace Tests\Feature;

use App\Filament\Resources\Plants\Schemas\PlantForm;
use App\Models\Plant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Care info and stock, as the app reads them from the public catalog. */
class PlantCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_care_info_is_returned_as_the_admin_set_it(): void
    {
        $this->plant(['watering' => 'twiceDaily', 'sunlight' => 'indirect', 'care_level' => 'expert', 'watering_tip' => 'Mist the leaves too.']);

        $this->getJson('/api/plants')
            ->assertOk()
            ->assertJsonPath('plants.0.watering', 'twiceDaily')
            ->assertJsonPath('plants.0.sunlight', 'indirect')
            ->assertJsonPath('plants.0.care_level', 'expert')
            ->assertJsonPath('plants.0.watering_tip', 'Mist the leaves too.');
    }

    public function test_a_plant_nobody_has_filled_in_has_no_care_info_and_is_in_stock(): void
    {
        $this->plant();

        $plant = $this->getJson('/api/plants')->assertOk()->json('plants.0');

        foreach (['watering', 'sunlight', 'care_level', 'watering_tip'] as $field) {
            $this->assertArrayHasKey($field, $plant);
            $this->assertNull($plant[$field]);
        }

        $this->assertTrue($plant['in_stock']);
    }

    public function test_a_sold_out_plant_stays_in_the_catalog(): void
    {
        $this->plant(['in_stock' => false]);

        $this->getJson('/api/plants')
            ->assertOk()
            ->assertJsonCount(1, 'plants')
            ->assertJsonPath('plants.0.in_stock', false);
    }

    /** The app hides a value it doesn't know, so an option added on one side only would vanish quietly. */
    public function test_the_admin_form_offers_the_same_care_options_as_the_app(): void
    {
        $this->assertSame($this->appOptions('Models/PlantCare.swift', 'WateringInterval', 'title'), PlantForm::WATERING);
        $this->assertSame($this->appOptions('Models/PlantCare.swift', 'SunlightNeed', 'title'), PlantForm::SUNLIGHT);
        $this->assertSame($this->appOptions('Models/MyPlantModel.swift', 'CareLevel', 'shortName'), PlantForm::CARE_LEVELS);
    }

    /** Reads the `case .weekly: return "Weekly"` lines out of a Swift enum's label property. */
    private function appOptions(string $file, string $enum, string $property): array
    {
        $path = base_path('../PP/Frontend/'.$file);

        if (! is_file($path)) {
            $this->markTestSkipped('The app\'s source is not next to the backend.');
        }

        preg_match("/enum {$enum}\\b.*?var {$property}: LocalizedStringResource \\{\\s*switch self \\{(.*?)\\}/s", file_get_contents($path), $body);
        preg_match_all('/case \.(\w+):\s+return "([^"]+)"/', $body[1] ?? '', $cases);

        return array_combine($cases[1], $cases[2]);
    }

    private function plant(array $attributes = []): Plant
    {
        return Plant::create($attributes + [
            'image' => 'test.png', 'name' => 'Monstera', 'type' => 'Indoor',
            'type_plant' => 'indoorPlant', 'price' => 18, 'description' => 'Test plant.',
        ]);
    }
}
