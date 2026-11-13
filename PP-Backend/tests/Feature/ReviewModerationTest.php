<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Reporting a review and blocking its author change what the reporter sees, and nobody else. */
class ReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;
    private User $bob;
    private User $carol;
    private Plant $plant;
    private Review $bobsReview;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = User::forceCreate(['name' => 'Alice', 'email' => 'alice@example.test', 'password' => 'secret123']);
        $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.test', 'password' => 'secret123']);
        $this->carol = User::forceCreate(['name' => 'Carol', 'email' => 'carol@example.test', 'password' => 'secret123']);

        $this->plant = $this->catalogPlant('Monstera');
        $this->bobsReview = Review::create(['plant_id' => $this->plant->id, 'user_id' => $this->bob->id, 'rating' => 1, 'body' => 'Rude words']);
        Review::create(['plant_id' => $this->plant->id, 'user_id' => $this->carol->id, 'rating' => 5, 'body' => 'Lovely']);
    }

    public function test_reporting_and_blocking_need_a_token(): void
    {
        $this->postJson("/api/reviews/{$this->bobsReview->id}/report", ['reason' => 'spam'])->assertUnauthorized();
        $this->postJson("/api/reviews/{$this->bobsReview->id}/block")->assertUnauthorized();
        $this->getJson('/api/blocked_users')->assertUnauthorized();

        $this->assertSame(0, ReviewReport::count());
    }

    public function test_a_reported_review_disappears_for_the_reporter_only(): void
    {
        Sanctum::actingAs($this->alice);

        $this->postJson("/api/reviews/{$this->bobsReview->id}/report", ['reason' => 'offensive'])
            ->assertOk()
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.author_name', 'Carol');

        $this->getJson('/api/reviews?plant_id='.$this->plant->id)->assertJsonCount(1, 'reviews');

        // reporting again changes the reason rather than stacking
        $this->postJson("/api/reviews/{$this->bobsReview->id}/report", ['reason' => 'spam'])->assertOk();
        $this->assertSame('spam', ReviewReport::sole()->reason);
        $this->assertSame($this->alice->id, (int) ReviewReport::sole()->user_id);

        // still visible to everyone else, and still counted, until an admin hides it
        Sanctum::actingAs($this->carol);
        $this->getJson('/api/reviews?plant_id='.$this->plant->id)
            ->assertJsonCount(2, 'reviews')
            ->assertJsonPath('summary.reviews_count', 2);
    }

    public function test_a_report_needs_a_known_reason_and_someone_elses_review(): void
    {
        Sanctum::actingAs($this->alice);

        $this->postJson("/api/reviews/{$this->bobsReview->id}/report", ['reason' => 'because'])->assertStatus(422);
        $this->postJson("/api/reviews/{$this->bobsReview->id}/report")->assertStatus(422);
        $this->postJson('/api/reviews/999999/report', ['reason' => 'spam'])->assertNotFound()->assertJson(['success' => false]);

        Sanctum::actingAs($this->bob);

        $this->postJson("/api/reviews/{$this->bobsReview->id}/report", ['reason' => 'spam'])->assertStatus(422);
        $this->postJson("/api/reviews/{$this->bobsReview->id}/block")->assertStatus(422);

        $this->assertSame(0, ReviewReport::count());
        $this->assertSame(0, $this->bob->blockedUsers()->count());
    }

    public function test_blocking_hides_everything_the_author_wrote_until_they_are_unblocked(): void
    {
        $fern = $this->catalogPlant('Fern');
        Review::create(['plant_id' => $fern->id, 'user_id' => $this->bob->id, 'rating' => 2, 'body' => 'More rude words']);

        Sanctum::actingAs($this->alice);

        $this->postJson("/api/reviews/{$this->bobsReview->id}/block")
            ->assertOk()
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.author_name', 'Carol');
        // a second tap is harmless
        $this->postJson("/api/reviews/{$this->bobsReview->id}/block")->assertOk();

        $this->getJson('/api/reviews?plant_id='.$fern->id)->assertJsonCount(0, 'reviews');

        $this->getJson('/api/blocked_users')
            ->assertOk()
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.id', $this->bob->id)
            ->assertJsonPath('users.0.name', 'Bob');

        // Carol blocked nobody
        Sanctum::actingAs($this->carol);
        $this->getJson('/api/blocked_users')->assertJsonCount(0, 'users');
        $this->getJson('/api/reviews?plant_id='.$fern->id)->assertJsonCount(1, 'reviews');
        // and can't lift Alice's block
        $this->deleteJson('/api/blocked_users/'.$this->bob->id)->assertOk();

        Sanctum::actingAs($this->alice);
        $this->getJson('/api/blocked_users')->assertJsonCount(1, 'users');

        $this->deleteJson('/api/blocked_users/'.$this->bob->id)->assertOk()->assertJson(['success' => true]);

        $this->getJson('/api/blocked_users')->assertJsonCount(0, 'users');
        $this->getJson('/api/reviews?plant_id='.$fern->id)->assertJsonCount(1, 'reviews');
    }

    public function test_guests_still_see_every_visible_review(): void
    {
        Sanctum::actingAs($this->alice);
        $this->postJson("/api/reviews/{$this->bobsReview->id}/block")->assertOk();

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/reviews?plant_id='.$this->plant->id)->assertOk()->assertJsonCount(2, 'reviews');
    }

    public function test_reports_go_when_the_review_or_the_reporter_does(): void
    {
        ReviewReport::create(['review_id' => $this->bobsReview->id, 'user_id' => $this->alice->id, 'reason' => 'spam']);
        ReviewReport::create(['review_id' => $this->bobsReview->id, 'user_id' => $this->carol->id, 'reason' => 'other']);

        $this->assertSame(2, $this->bobsReview->reports()->count());

        $this->carol->delete();
        $this->assertSame(1, ReviewReport::count());

        $this->bobsReview->delete();
        $this->assertSame(0, ReviewReport::count());
    }

    private function catalogPlant(string $name): Plant
    {
        return Plant::create([
            'image' => 'test.png', 'name' => $name, 'type' => 'Indoor',
            'type_plant' => 'indoorPlant', 'price' => 18, 'description' => 'Test plant.',
        ]);
    }
}
