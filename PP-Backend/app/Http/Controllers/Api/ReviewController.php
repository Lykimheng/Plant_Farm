<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plant;
use App\Models\Review;
use App\Models\ReviewReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Customer reviews. Ratings only originate here — the admin panel can moderate
 * what customers wrote but never author or edit it.
 */
class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $plantId = (int) $request->query('plant_id', 0);
        // public route: a bearer token, when sent, only decides which review is "mine"
        $userId  = (int) $request->user('sanctum')?->id;

        $plant = Plant::find($plantId);

        if (! $plant) {
            return response()->json(['success' => false, 'message' => 'Plant not found.'], 404);
        }

        return $this->payload($plant, $userId);
    }

    public function store(Request $request)
    {
        $plantId = (int) $request->input('plant_id', 0);
        $userId  = $request->user()->id;
        $rating  = (int) $request->input('rating', 0);
        $body    = trim((string) $request->input('body', ''));

        $plant = Plant::find($plantId);

        if (! $plant) {
            return response()->json(['success' => false, 'message' => 'Plant not found.'], 404);
        }

        if ($rating < 1 || $rating > 5) {
            return response()->json([
                'success' => false,
                'message' => 'Pick between 1 and 5 stars.',
            ], 422);
        }

        $review = Review::updateOrCreate(
            ['plant_id' => $plantId, 'user_id' => $userId],
            ['rating' => $rating, 'body' => $body === '' ? null : $body]
        );

        // If an admin had hidden this person's review, editing it brings it back
        // rather than leaving them silently shadow-banned.
        if ($review->isHidden()) {
            $review->forceFill(['hidden_at' => null])->save();
        }

        return $this->payload($plant->fresh(), $userId);
    }

    public function destroy(Request $request)
    {
        $plantId  = (int) $request->input('plant_id', 0);
        $userId   = $request->user()->id;
        $reviewId = (int) $request->input('review_id', 0);

        $plant = Plant::find($plantId);

        if (! $plant) {
            return response()->json(['success' => false, 'message' => 'Plant not found.'], 404);
        }

        // only the author may remove their own review
        $review = $plant->reviews()->where('user_id', $userId)->find($reviewId);

        if (! $review) {
            return response()->json(['success' => false, 'message' => 'Review not found.'], 404);
        }

        $review->delete();

        return $this->payload($plant->fresh(), $userId);
    }

    /**
     * Flags a review for the admins. The reporter stops seeing it straight
     * away; everyone else still does until an admin hides it.
     */
    public function report(Request $request, Review $review)
    {
        $userId = (int) $request->user()->id;
        $reason = (string) $request->input('reason', '');

        if (! in_array($reason, ReviewReport::REASONS, true)) {
            return response()->json(['success' => false, 'message' => 'Choose a reason for the report.'], 422);
        }

        if ((int) $review->user_id === $userId) {
            return response()->json(['success' => false, 'message' => "You can't report your own review."], 422);
        }

        ReviewReport::updateOrCreate(
            ['review_id' => $review->id, 'user_id' => $userId],
            ['reason' => $reason]
        );

        return $this->payload($review->plant, $userId);
    }

    /** Hides everything this review's author has written from the person blocking them. */
    public function blockAuthor(Request $request, Review $review)
    {
        $userId = (int) $request->user()->id;

        if ((int) $review->user_id === $userId) {
            return response()->json(['success' => false, 'message' => "You can't block yourself."], 422);
        }

        $request->user()->blockedUsers()->syncWithoutDetaching([$review->user_id]);

        return $this->payload($review->plant, $userId);
    }

    /**
     * Every endpoint returns this same shape so the client can replace its state
     * wholesale after any change instead of re-fetching the plant too.
     */
    private function payload(Plant $plant, int $userId)
    {
        $reviews = $plant->reviews()
            ->visible()
            // what this viewer reported, and anyone they blocked, stays out of their list
            ->when($userId !== 0, fn ($query) => $query
                ->whereNotIn('id', DB::table('review_reports')->where('user_id', $userId)->select('review_id'))
                ->whereNotIn('user_id', DB::table('user_blocks')->where('user_id', $userId)->select('blocked_user_id')))
            ->with('user')
            ->latest()
            ->limit(100)
            ->get();

        $mine = $userId !== 0
            ? $plant->reviews()->where('user_id', $userId)->with('user')->first()
            : null;

        return response()->json([
            'success' => true,
            'summary' => [
                'rating'        => (float) $plant->rating,
                'reviews_count' => (int) $plant->counting,
                'distribution'  => $plant->ratingDistribution(),
                'has_rating'    => (int) $plant->counting > 0,
            ],
            'reviews'   => $reviews->map(fn (Review $r) => $this->reviewPayload($r, $userId))->values(),
            // Included even when hidden so the author still sees their own text.
            'my_review' => $mine ? $this->reviewPayload($mine, $userId) : null,
            'my_review_hidden' => $mine?->isHidden() ?? false,
            'can_review' => $userId !== 0,
        ]);
    }

    private function reviewPayload(Review $review, int $viewerId): array
    {
        $avatar = $review->user?->avatar;

        return [
            'id'          => (int) $review->id,
            'rating'      => (int) $review->rating,
            'body'        => $review->body,
            'author_name' => $review->user?->name ?? 'Someone',
            'author_avatar' => filled($avatar)
                ? url('uploads/avatars/'.rawurlencode($avatar))
                : '',
            'is_mine'     => $review->user_id === $viewerId,
            'created_at'  => optional($review->created_at)->format('Y-m-d H:i:s'),
            'updated_at'  => optional($review->updated_at)->format('Y-m-d H:i:s'),
        ];
    }
}
