<?php

namespace App\Handlers\Shopify;

use App\Models\Item;
use App\Models\Order;
use App\Models\ShopifyInstall;
use App\Models\ShopSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderCreated implements ShopifyWebhookHandlerInterface
{
    public function __construct()
    {
        //
    }

    public function handle(ShopifyInstall $install, array $payload): void
    {
        $shopSession = ShopSession::query()
            ->where('shop_id', $install->shop_id)
            ->find($payload['shop_session_id'] ?? null);

        if ($shopSession === null) {
            Log::info('Shopify order skipped: it has no shop session from this shop', [
                'shop_domain' => $install->shop_domain,
                'external_order_id' => $payload['external_order_id'],
            ]);

            return;
        }

        $lineItemTitle = $payload['line_items'][0]['title'] ?? null;
        $purchasedItem = $this->purchasedItem($install->shop_id, $lineItemTitle);

        if ($purchasedItem === null) {
            Log::info('Shopify order skipped: its line item does not match an item from this shop', [
                'shop_domain' => $install->shop_domain,
                'external_order_id' => $payload['external_order_id'],
                'line_item_title' => $lineItemTitle,
            ]);

            return;
        }

        $amount = $this->castTotalPrice($payload['total_price']);

        DB::transaction(function () use ($install, $shopSession, $payload, $amount, $purchasedItem): void {
            $order = Order::query()->firstOrCreate(
                ['external_order_id' => $payload['external_order_id']],
                [
                    'shop_id' => $install->shop_id,
                    'game_session_id' => $shopSession->game_session_id,
                    'shop_session_id' => $shopSession->id,
                    'total' => $amount,
                    'payload' => $payload,
                ],
            );

            if (! $order->wasRecentlyCreated) {
                return;
            }
            // add to inventory() syncWithoutDetaching, same as attach
            // but safer, sees the item is already linked and skips it.
            $shopSession->gameSession->inventory()->syncWithoutDetaching($purchasedItem);
            $shopSession->gameSession->deductCredits($amount);
        });

    }

    private function castTotalPrice(mixed $price): int
    {
        return (int) round((float) $price * 100);
    }

    private function purchasedItem(int $shopId, ?string $sprite_key): ?Item
    {
        if ($sprite_key === null) {
            return null;
        }

        return Item::query()
            ->where('shop_id', $shopId)
            ->where('sprite_key', '=', $sprite_key)
            ->first();
    }
}
