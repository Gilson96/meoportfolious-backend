<?php

namespace App\Handlers\Shopify;

use App\Events\GameSessionInventoryUpdated;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\ShopifyInstall;
use App\Models\ShopSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class OrderCreated
{
    public function handle(ShopifyInstall $install, array $payload): void
    {
        $logContext = [
            'shop_domain' => $install->shop_domain,
            'shop_id' => $install->shop_id,
            'external_order_id' => $payload['external_order_id'],
            'shop_session_id' => $payload['shop_session_id'] ?? null,
        ];

        Log::info('Shopify order handler: started', $logContext);

        $shopSession = ShopSession::query()
            ->where('shop_id', $install->shop_id)
            ->find($payload['shop_session_id'] ?? null);

        if ($shopSession === null) {
            Log::info('Shopify order skipped: it has no shop session from this shop', [
                ...$logContext,
            ]);

            return;
        }

        $logContext['game_session_id'] = $shopSession->game_session_id;

        Log::info('Shopify order handler: shop session found', [
            ...$logContext,
            'shop_session_closed_at' => $shopSession->closed_at?->toIso8601String(),
        ]);

        $lineItemTitle = $payload['line_items'] ?? null;
        $purchasedItem = is_string($lineItemTitle)
            ? $this->purchasedItem($install->shop_id, Str::slug($lineItemTitle, '_'))
            : null;

        if ($purchasedItem === null) {
            Log::info('Shopify order skipped: its line item does not match an item from this shop', [
                ...$logContext,
                'line_item_title' => $lineItemTitle,
            ]);

            return;
        }

        Log::info('Shopify order handler: line item matched an item', [
            ...$logContext,
            'line_item_title' => $lineItemTitle,
            'item_id' => $purchasedItem->id,
        ]);

        $amount = $this->castTotalPrice($payload['total_price']);

        $updatedGameSession = DB::transaction(function () use ($shopSession, $payload, $amount, $purchasedItem, $install, $logContext): ?GameSession {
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
                Log::info('Shopify order skipped: it was already recorded (webhook retry)', [
                    ...$logContext,
                    'order_id' => $order->id,
                ]);

                return null;
            }

            try {
                // add to inventory() syncWithoutDetaching, same as attach
                // but safer, sees the item is already linked and skips it.
                $shopSession->gameSession->inventory()->syncWithoutDetaching($purchasedItem);
                $shopSession->gameSession->deductCredits($amount);
                $shopSession->gameSession->update([
                    $purchasedItem->type === 'pet' ? 'equipped_pet_id' : 'equipped_item_id' => $purchasedItem->id,
                ]);
            } catch (Throwable $exception) {
                Log::error('Shopify order handler: failed to add item to inventory or deduct credits', [
                    ...$logContext,
                    'order_id' => $order->id,
                    'item_id' => $purchasedItem->id,
                    'exception' => $exception->getMessage(),
                ]);

                throw $exception;
            }

            Log::info('Shopify order handler: order recorded, item added to inventory and credits deducted', [
                ...$logContext,
                'order_id' => $order->id,
                'item_id' => $purchasedItem->id,
                'credits_deducted' => $amount,
                'credits_left' => $shopSession->gameSession->credits,
            ]);

            return $shopSession->gameSession;
        });

        if ($updatedGameSession !== null) {
            GameSessionInventoryUpdated::dispatch($shopSession->gameSession, [$purchasedItem->sprite_key]);
        }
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
