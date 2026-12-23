<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banner;

class BannerController extends Controller
{
    public function index()
    {
        $banners = Banner::active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Banner $banner) => [
                'id'          => (int) $banner->id,
                'image'       => $banner->imageUrl(),
                'description' => $banner->description,
                'plant_id'    => $banner->plant_id,
            ]);

        return response()->json([
            'success' => true,
            'banners' => $banners,
        ]);
    }
}
