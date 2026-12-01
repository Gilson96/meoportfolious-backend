<?php

use App\Events\GameSessionInventoryUpdated;
use App\Handlers\BigCommerce\OrderPaid;
use App\Models\BigCommerceInstall;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->shop = Shop::create(['config' => ['sprite_key' => 'pet_shop', 'provider' => 'bigcommerce']]);
    $this->install = BigCommerceInstall::create([
        'store_hash' => 'abc123',
        'access_token' => 'token',
        'scopes' => '',
    ]);
    $this->install->shop()->associate($this->shop)->save();

    $this->gameSession = GameSession::create(['credits' => GameSession::INITIAL_CREDITS, 'expires_at' => now()->addHour()]);
    $this->shopSession = ShopSession::create([
        'game_session_id' => $this->gameSession->id,
        'shop_id' => $this->shop->id,
        'external_cart_id' => 'cart-1',
    ]);

    $this->pet = Item::create([
        'shop_id' => $this->shop->id,
        'sprite_key' => 'golden_retriever',
        'textureURL' => '/golden_retriever.png',
        'atlasURL' => '/golden_retriever_atlas.json',
        'type' => 'pet',
    ]);
});

function fakeBigCommerceOrder(string $cartId = 'cart-1'): void
{
    Http::fake([
        '*/v2/orders/55/products' => Http::response([['name' => 'Golden Retriever']]),
        '*/v2/orders/55' => Http::response(['id' => 55, 'status_id' => 11, 'cart_id' => $cartId, 'total_inc_tax' => '12.0000']),
    ]);
}

test('a paid order matched by cart id is recorded, the pet is added to the inventory and credits are deducted', function () {
    Event::fake([GameSessionInventoryUpdated::class]);
    fakeBigCommerceOrder();

    app(OrderPaid::class)->handle($this->install, 55);

    $order = Order::query()->where('external_order_id', 'abc123:55')->firstOrFail();

    expect($order->total)->toBe(1200)
        ->and($order->shop_session_id)->toBe($this->shopSession->id)
        ->and($this->gameSession->inventory()->pluck('items.id')->all())->toBe([$this->pet->id])
        ->and($this->gameSession->fresh()->credits)->toBe(GameSession::INITIAL_CREDITS - 1200);

    Event::assertDispatched(GameSessionInventoryUpdated::class);
});

test('an order whose cart is not linked to a shop session is skipped', function () {
    Event::fake([GameSessionInventoryUpdated::class]);
    fakeBigCommerceOrder('other-cart');

    app(OrderPaid::class)->handle($this->install, 55);

    expect(Order::count())->toBe(0);
    Event::assertNotDispatched(GameSessionInventoryUpdated::class);
});

test('an order handled twice is only recorded once', function () {
    Event::fake([GameSessionInventoryUpdated::class]);
    fakeBigCommerceOrder();

    app(OrderPaid::class)->handle($this->install, 55);
    app(OrderPaid::class)->handle($this->install, 55);

    expect(Order::count())->toBe(1)
        ->and($this->gameSession->fresh()->credits)->toBe(GameSession::INITIAL_CREDITS - 1200);
});
