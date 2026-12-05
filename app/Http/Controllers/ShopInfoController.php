<?php

namespace App\Http\Controllers;

use App\Models\ShopInfo;
use Illuminate\Http\JsonResponse;

class ShopInfoController extends Controller
{
    /**
     * Every shop's guidepost info, keyed by the shop's sprite_key.
     */
    public function index(): JsonResponse
    {
        $shopInfos = ShopInfo::query()->get()->keyBy('sprite_key')->map(
            fn (ShopInfo $shopInfo): array => $shopInfo->only(['title', 'tagline', 'pitch', 'built', 'skills'])
        );

        return response()->json($shopInfos);
    }
}
