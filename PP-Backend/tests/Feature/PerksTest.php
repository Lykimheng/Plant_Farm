<?php

namespace Tests\Feature;

use App\Filament\Resources\Perks\Schemas\PerkForm;
use App\Models\Perk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The perk cards on Home: what the app is given, in both languages. */
class PerksTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_starts_with_the_three_cards_the_app_already_showed(): void
    {
        $perks = $this->getJson('/api/perks')
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonCount(3, 'perks')
            ->json('perks');

        $this->assertSame(['Membership', 'Five free coupons', 'Free delivery'], array_column($perks, 'title'));

        foreach ($perks as $perk) {
            $this->assertSame(['id', 'icon', 'title', 'title_km', 'subtitle', 'subtitle_km'], array_keys($perk));
            $this->assertArrayHasKey($perk['icon'], PerkForm::ICONS);
            $this->assertMatchesRegularExpression('/\p{Khmer}/u', $perk['title_km']);
            $this->assertMatchesRegularExpression('/\p{Khmer}/u', $perk['subtitle_km']);
        }
    }

    public function test_only_active_perks_come_back_in_the_admins_order(): void
    {
        Perk::query()->delete();
        $this->perk('Second', ['sort_order' => 2]);
        $this->perk('Hidden', ['sort_order' => 1, 'is_active' => false]);
        $this->perk('First', ['sort_order' => 1]);

        $this->getJson('/api/perks')
            ->assertOk()
            ->assertJsonCount(2, 'perks')
            ->assertJsonPath('perks.0.title', 'First')
            ->assertJsonPath('perks.1.title', 'Second');
    }

    public function test_an_empty_list_is_a_real_answer(): void
    {
        Perk::query()->update(['is_active' => false]);

        $this->getJson('/api/perks')->assertOk()->assertExactJson(['success' => true, 'perks' => []]);
    }

    public function test_a_new_perk_goes_last_and_can_be_english_only(): void
    {
        $this->assertSame(4, $this->perk('Newest')->sort_order);

        $this->getJson('/api/perks')
            ->assertJsonPath('perks.3.title', 'Newest')
            ->assertJsonPath('perks.3.title_km', null)
            ->assertJsonPath('perks.3.subtitle_km', null);
    }

    private function perk(string $title, array $attributes = []): Perk
    {
        return Perk::create($attributes + ['icon' => 'gift', 'title' => $title, 'subtitle' => 'Test perk.']);
    }
}
