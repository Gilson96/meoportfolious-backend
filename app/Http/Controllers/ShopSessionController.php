<?php

namespace App\Http\Controllers;

use App\Models\GameSession;
use App\Models\Shop;
use App\Models\ShopSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ShopSessionController extends Controller
{
    public function create(Shop $shop, GameSession $game_session): JsonResponse
    {
        $shopSession = ShopSession::create([
            'game_session_id' => $game_session->id,
            'shop_id' => $shop->id,
            'expires_at' => now()->addHour(),
        ]);

        return response()->json([
            ...$shopSession->toArray(),
            'purchase_token' => $shopSession->purchaseToken(),
        ], Response::HTTP_CREATED);
    }

    public function show(ShopSession $shop_session): ShopSession
    {
        return $shop_session->load('shop');
    }

    public function destroy(ShopSession $shop_session): Response
    {
        $shop_session->update(['closed_at' => now()]);

        return response()->noContent();
    }

    public function shopSessionOrders(Request $request) {}
}
