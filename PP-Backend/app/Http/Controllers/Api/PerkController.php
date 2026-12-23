<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Perk;

class PerkController extends Controller
{
    /** Both languages, so the app can switch without asking again. */
    public function index()
    {
        $perks = Perk::active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'icon', 'title', 'title_km', 'subtitle', 'subtitle_km']);

        return response()->json([
            'success' => true,
            'perks'   => $perks,
        ]);
    }
}
