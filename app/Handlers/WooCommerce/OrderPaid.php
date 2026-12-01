<?php

namespace App\Handlers\WooCommerce;

use App\Events\GameSessionInventoryUpdated;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\ShopSession;
use App\Models\WooCommerceInstall;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrderPaid implements WooCommerceWebhookHandlerInterface
{
    public const PAID_STATUSES = ['processing', 'completed'];

    public function handle(WooCommerceInstall $install, array $payload): void
    {
        $logContext = [
            'store_url' => $install->store_url,
            'shop_id' => $install->shop_id,
            'order_id' => $payload['id'] ?? null,
            'status' => $payload['status'] ?? null,
        ];

        Log::info('WooCommerce order handler: started', $logContext);

        if (! in_array($payload['status'] ?? null, self::PAID_STATUSES, true)) {
            Log::info('WooCommerce order skipped: it is not paid yet', $logContext);

            return;
        }

        $shopSession = ShopSession::query()
            ->where('shop_id', $install->shop_id)
            ->find($this->shopSessionId($payload));

        if ($shopSession === null) {
            Log::info('WooCommerce order skipped: it has no shop session from this shop', $logContext);

            return;
        }

        $logContext['shop_session_id'] = $shopSession->id;
        $logContext['game_session_id'] = $shopSession->game_session_id;

        $productName = $payload['line_items'][0]['name'] ?? null;
        $purchasedItem = $this->purchasedItem($install->shop_id, $productName);

        if ($purchasedItem === null) {
            Log::info('WooCommerce order skipped: its line item does not match an item from this shop', [
                ...$logContext,
                'product_name' => $productName,
            ]);

            return;
        }

        $amount = $this->castTotalPrice($payload['total'] ?? 0);

        $updatedGameSession = DB::transaction(function () use ($install, $payload, $shopSession, $purchasedItem, $amount, $logContext): ?GameSession {
            $order = Order::query()->firstOrCreate(
                ['external_order_id' => parse_url($install->store_url, PHP_URL_HOST).':'.$payload['id']],
                [
                    'shop_id' => $install->shop_id,
                    'game_session_id' => $shopSession->game_session_id,
                    'shop_session_id' => $shopSession->id,
                    'total' => $amount,
                    'payload' => $this->orderPayload($payload),
                ],
            );

            if (! $order->wasRecentlyCreated) {
                Log::info('WooCommerce order skipped: it was already recorded (webhook retry)', [
                    ...$logContext,
                    'order_id' => $order->id,
                ]);

                return null;
            }

            $shopSession->gameSession->inventory()->syncWithoutDetaching($purchasedItem);
            $shopSession->gameSession->deductCredits($amount);

            Log::info('WooCommerce order handler: order recorded, item added to inventory and credits deducted', [
                ...$logContext,
                'order_id' => $order->id,
                'item_id' => $purchasedItem->id,
                'credits_deducted' => $amount,
                'credits_left' => $shopSession->gameSession->credits,
            ]);

            return $shopSession->gameSession;
        });

        if ($updatedGameSession !== null) {
            GameSessionInventoryUpdated::dispatch($updatedGameSession);
        }
    }

    private function shopSessionId(array $payload): ?string
    {
        $shopSessionMeta = collect($payload['meta_data'] ?? [])->firstWhere('key', '_meoportfolious_shop_session_id');

        return $shopSessionMeta['value'] ?? null;
    }

    private function castTotalPrice(mixed $price): int
    {
        return (int) round((float) $price * 100);
    }

    private function orderPayload(array $payload): array
    {
        return [
            'id' => $payload['id'] ?? null,
            'status' => $payload['status'] ?? null,
            'total' => $payload['total'] ?? null,
            'currency' => $payload['currency'] ?? null,
            'line_items' => array_map(
                fn (array $lineItem): array => ['name' => $lineItem['name'] ?? null, 'quantity' => $lineItem['quantity'] ?? null],
                $payload['line_items'] ?? [],
            ),
        ];
    }

    private function purchasedItem(int $shopId, ?string $productName): ?Item
    {
        if ($productName === null) {
            return null;
        }

        return Item::query()
            ->where('shop_id', $shopId)
            ->where('sprite_key', '=', Str::slug($productName, '_'))
            ->first();
    }
}
