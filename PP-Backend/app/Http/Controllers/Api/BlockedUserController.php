<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/** The reviewers a customer has blocked; blocking itself happens from a review. */
class BlockedUserController extends Controller
{
    public function index(Request $request)
    {
        $users = $request->user()->blockedUsers()->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'users'   => $users->map(fn (User $user) => [
                'id'     => (int) $user->id,
                'name'   => $user->name,
                'avatar' => filled($user->avatar)
                    ? url('uploads/avatars/'.rawurlencode($user->avatar))
                    : '',
            ])->values(),
        ]);
    }

    public function destroy(Request $request, int $user)
    {
        $request->user()->blockedUsers()->detach($user);

        return response()->json([
            'success' => true,
            'message' => 'Unblocked.',
        ]);
    }
}
