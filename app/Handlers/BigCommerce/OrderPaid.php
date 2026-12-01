<?php

namespace App\Handlers\BigCommerce;

use App\Events\GameSessionInventoryUpdated;
use App\Http\Controllers\BigCommerceActionsController;
use App\Models\BigCommerceInstall;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\ShopSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class OrderPaid
{
    public const PAID_STATUS_IDS = [2, 3, 8, 9, 10, 11];

    public function __construct(public BigCommerceActionsController $bigCommerceActions) {}

    public function handle(BigCommerceInstall $install, int $order_id): void
    {
        $order = $this->bigCommerceActions->getOrder($install, $order_id);

        if ($order === null) {
            throw new RuntimeException("Could not fetch BBigCommerce order {$order_id}");
        }

        $logContext = [
            'store_hash' => $install->store_hash,
            'shop_id' => $install->shop_id,
            'order_id' => $order['id'],
            'status_id' => $order['status_id'],
            'cart_id' => $order['cart_id'] ?? null,
        ];

        if (! in_array($order['status_id'], self::PAID_STATUS_IDS, true)) {
            Log::info('BigCommerce order skipped: it is not paid yet', $logContext);

            return;
        }

        $shopSession = ShopSession::query()
            ->where('shop_id', $install->shop_id)
            ->where('external_cart_id', $order['cart_id'] ?? null)
            ->orderByDesc('created_at')
            ->first();

        if ($shopSession === null) {
            Log::info('BigCommerce order skipped: its cart not linked to a shop session from this shop', $logContext);

            return;
        }

        $logContext['shop_session_id'] = $shopSession->id;
        $logContext['game_session_id'] = $shopSession->game_session_id;

        $products = $this->bigCommerceActions->getOrderProducts($install, $order['id']);

        if ($products === null) {
            throw new RuntimeException("Could not fetch the products of BigCommerce order {$order['id']}");
        }

        $productName = $products[0]['name'] ?? null;
        $purchasedItem = $this->purchasedItem($install->shop_id, $productName);

        if ($purchasedItem === null) {
            Log::info('BigCommerce order skipped: its product does not match an item from this shop', [
                ...$logContext,
                'product_name' => $productName,
            ]);

            return;
        }

        $amount = $this->castTotalPrice($order['total_inc_tax']);

        $updateGameSession = DB::transaction(function () use ($install, $order, $shopSession, $purchasedItem, $amount, $productName, $logContext): ?GameSession {

            $savedOrder = Order::query()->firstOrCreate(
                ['external_order_id' => $install->store_hash.':'.$order['id']],
                [
                    'shop_id' => $install->shop_id,
                    'game_session_id' => $shopSession->game_session_id,
                    'shop_session_id' => $shopSession->id,
                    'total' => $amount,
                    'payload' => [
                        'order_id' => $order['id'],
                        'status_id' => $order['status_id'],
                        'cart_id' => $order['cart_id'] ?? null,
                        'total_inc_tax' => $order['total_inc_tax'],
                        'product_name' => $productName,
                    ],
                ],
            );

            if (! $savedOrder->wasRecentlyCreated) {
                Log::info('BigCommerce order skipped: it was already recorded', [
                    ...$logContext,
                    'saved_order_id' => $savedOrder->id,
                ]);

                return null;
            }

            $shopSession->gameSession->inventory()->syncWithoutDetaching($purchasedItem);
            $shopSession->gameSession->deductCredits($amount);

            Log::info('BigCommerce order handler: order recorded, item added to inventory and credits deducted', [
                ...$logContext,
                'saved_order_id' => $savedOrder->id,
                'item_id' => $purchasedItem->id,
                'credits_deducted' => $amount,
            ]);

            return $shopSession->gameSession;
        });

        if ($updateGameSession !== null) {
            GameSessionInventoryUpdated::dispatch($updateGameSession);
        }

    }

    private function castTotalPrice(mixed $price): int
    {
        return (int) round((float) $price * 100);
    }

    private function purchasedItem(int $shopId, ?string $productName): ?Item
    {
        if ($productName === null) {
            return null;
        }

        return Item::query()
            ->where('shop_id', $shopId)
            ->where('sprite_key', Str::slug($productName, '_'))
            ->first();
    }
}
