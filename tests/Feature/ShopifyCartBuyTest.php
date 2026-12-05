<?php

use App\Events\GameSessionInventoryUpdated;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use App\Models\ShopSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->shop = Shop::create(['config' => ['sprite_key' => 'clothes_shop']]);
    ShopifyInstall::factory()->for($this->shop)->create([
        'shop_domain' => 'clothes.myshopify.com',
        'access_token' => 'shpat_secret',
    ]);

    $this->gameSession = GameSession::create(['credits' => 10000, 'expires_at' => now()->addHour()]);
    $this->shopSession = ShopSession::create(['game_session_id' => $this->gameSession->id, 'shop_id' => $this->shop->id]);

    $this->hat = cartBuyItem($this->shop, 'red_hat', '111');
    $this->shirt = cartBuyItem($this->shop, 'blue_shirt', '222');

    Http::fake([
        'clothes.myshopify.com/*' => Http::response(['data' => ['nodes' => [
            ['id' => 'gid://shopify/Product/111', 'priceRangeV2' => ['minVariantPrice' => ['amount' => '19.99']]],
            ['id' => 'gid://shopify/Product/222', 'priceRangeV2' => ['minVariantPrice' => ['amount' => '30.00']]],
            ['id' => 'gid://shopify/Product/444', 'priceRangeV2' => ['minVariantPrice' => ['amount' => '40.00']]],
            ['id' => 'gid://shopify/Product/333', 'priceRangeV2' => ['minVariantPrice' => ['amount' => '50.00']]],
        ]]]),
    ]);
});

function cartBuyItem(Shop $shop, string $spriteKey, string $productId, bool $active = true): Item
{
    return Item::create([
        'shop_id' => $shop->id,
        'external_product_id' => $productId,
        'sprite_key' => $spriteKey,
        'textureURL' => "https://example.com/{$spriteKey}.png",
        'atlasURL' => "https://example.com/{$spriteKey}.json",
        'active' => $active,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function cartBuyPayload(ShopSession $shopSession, array $overrides = []): array
{
    return [
        'shop_session_id' => $shopSession->id,
        'purchase_token' => $shopSession->purchaseToken(),
        'cart_id' => 'abc123',
        'items' => [
            ['product_id' => '111', 'quantity' => 1],
        ],
        ...$overrides,
    ];
}

test('a cart purchase adds the items to the inventory and deducts the prices fetched from shopify', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $payload = cartBuyPayload($this->shopSession, [
        'items' => [
            ['product_id' => '111', 'quantity' => 1],
            ['product_id' => 222, 'quantity' => 3],
        ],
    ]);

    $this->postJson(route('shopify.cart-buy'), $payload)
        ->assertOk()
        ->assertExactJson([
            'credits' => 10000 - 4999,
            'purchased' => ['red_hat', 'blue_shirt'],
        ]);

    $order = Order::query()->sole();

    expect($order->external_order_id)->toBe('cart-'.md5('abc123|'.$this->shopSession->id.'|111,222'))
        ->and($order->shop_id)->toBe($this->shop->id)
        ->and($order->game_session_id)->toBe($this->gameSession->id)
        ->and($order->shop_session_id)->toBe($this->shopSession->id)
        ->and($order->total)->toBe(4999)
        ->and($order->payload['cart_id'])->toBe('abc123')
        ->and($this->gameSession->inventory()->pluck('items.id')->sort()->values()->all())->toBe([$this->hat->id, $this->shirt->id])
        ->and($this->gameSession->fresh()->credits)->toBe(10000 - 4999);

    Event::assertDispatchedTimes(GameSessionInventoryUpdated::class, 1);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://clothes.myshopify.com/admin/api/2026-10/graphql.json'
        && $request->hasHeader('X-Shopify-Access-Token', 'shpat_secret')
        && $request['variables']['ids'] === ['gid://shopify/Product/111', 'gid://shopify/Product/222']);
});

test('the quantity does not change the amount charged', function () {
    $payload = cartBuyPayload($this->shopSession, [
        'items' => [['product_id' => '111', 'quantity' => 5]],
    ]);

    $this->postJson(route('shopify.cart-buy'), $payload)
        ->assertOk()
        ->assertJson(['credits' => 10000 - 1999]);
});

test('an owned outfit that is not being worn can be bought again and is equipped', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $this->gameSession->inventory()->attach([$this->hat->id, $this->shirt->id]);
    $this->gameSession->update(['equipped_item_id' => $this->shirt->id]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))
        ->assertOk()
        ->assertExactJson([
            'credits' => 10000 - 1999,
            'purchased' => ['red_hat'],
        ]);

    expect($this->gameSession->fresh()->equipped_item_id)->toBe($this->hat->id)
        ->and($this->gameSession->inventory()->count())->toBe(2);

    Event::assertDispatched(GameSessionInventoryUpdated::class, fn ($event) => $event->purchased === ['red_hat']);
});

test('the outfit being worn cannot be bought again', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $this->gameSession->inventory()->attach($this->hat);
    $this->gameSession->update(['equipped_item_id' => $this->hat->id]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))
        ->assertUnprocessable()
        ->assertJson(['message' => 'You are already wearing this.']);

    expect(Order::query()->exists())->toBeFalse()
        ->and($this->gameSession->fresh()->credits)->toBe(10000);

    Event::assertNotDispatched(GameSessionInventoryUpdated::class);
});

test('buying the summer dress, then the formal dress, then the summer dress again works', function () {
    $summer = $this->hat;
    $formal = $this->shirt;
    $buy = fn (string $productId, string $cartId) => $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, [
        'cart_id' => $cartId,
        'items' => [['product_id' => $productId, 'quantity' => 1]],
    ]));

    $buy('111', 'a')->assertOk();
    $buy('111', 'b')->assertUnprocessable();
    $buy('222', 'c')->assertOk();
    $buy('111', 'd')->assertOk();

    expect($this->gameSession->fresh()->equipped_item_id)->toBe($summer->id)
        ->and($formal->id)->not->toBe($summer->id);
});

test('the pet in use cannot be bought again, but an owned pet that is not in use can', function () {
    $dog = cartBuyItem($this->shop, 'dog', '333');
    $cat = cartBuyItem($this->shop, 'cat', '444');
    $this->gameSession->update(['credits' => 100000]);
    $dog->update(['type' => 'pet']);
    $cat->update(['type' => 'pet']);
    $buy = fn (string $productId, string $cartId) => $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, [
        'cart_id' => $cartId,
        'items' => [['product_id' => $productId, 'quantity' => 1]],
    ]));

    $buy('333', 'a')->assertOk();
    $buy('333', 'b')->assertUnprocessable()->assertJson(['message' => 'This pet is already with you.']);
    $buy('444', 'c')->assertOk();
    $buy('333', 'd')->assertOk();

    expect($this->gameSession->fresh()->equipped_pet_id)->toBe($dog->id);
});

test('a cart purchase is rejected when the game session does not have enough credits', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $this->gameSession->update(['credits' => 1998]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))
        ->assertUnprocessable()
        ->assertJson(['message' => 'Not enough credits.']);

    expect(Order::query()->exists())->toBeFalse()
        ->and($this->gameSession->inventory()->exists())->toBeFalse()
        ->and($this->gameSession->fresh()->credits)->toBe(1998);

    Event::assertNotDispatched(GameSessionInventoryUpdated::class);
});

test('a cart with an unknown product is rejected', function () {
    $payload = cartBuyPayload($this->shopSession, [
        'items' => [
            ['product_id' => '111', 'quantity' => 1],
            ['product_id' => '999', 'quantity' => 1],
        ],
    ]);

    $this->postJson(route('shopify.cart-buy'), $payload)
        ->assertUnprocessable()
        ->assertJson(['message' => 'One or more items in the cart are not available.']);

    expect(Order::query()->exists())->toBeFalse();
});

test('a cart with an inactive item or an item from another shop is rejected', function () {
    cartBuyItem($this->shop, 'green_scarf', '333', active: false);
    $otherShop = Shop::create(['config' => ['sprite_key' => 'hats_shop']]);
    cartBuyItem($otherShop, 'other_hat', '444');

    foreach (['333', '444'] as $productId) {
        $payload = cartBuyPayload($this->shopSession, ['items' => [['product_id' => $productId, 'quantity' => 1]]]);

        $this->postJson(route('shopify.cart-buy'), $payload)->assertUnprocessable();
    }

    expect(Order::query()->exists())->toBeFalse();
});

test('a cart purchase fails without charging when shopify does not return the price', function () {
    cartBuyItem($this->shop, 'green_scarf', '555');

    $payload = cartBuyPayload($this->shopSession, ['items' => [['product_id' => '555', 'quantity' => 1]]]);

    $this->postJson(route('shopify.cart-buy'), $payload)->assertStatus(502);

    expect(Order::query()->exists())->toBeFalse()
        ->and($this->gameSession->fresh()->credits)->toBe(10000);
});

test('a repeated cart id does not record the purchase or charge twice', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $payload = cartBuyPayload($this->shopSession);

    $this->postJson(route('shopify.cart-buy'), $payload)->assertOk();
    $this->postJson(route('shopify.cart-buy'), $payload)
        ->assertOk()
        ->assertExactJson([
            'credits' => 10000 - 1999,
            'purchased' => ['red_hat'],
        ]);

    expect(Order::query()->count())->toBe(1)
        ->and($this->gameSession->inventory()->count())->toBe(1)
        ->and($this->gameSession->fresh()->credits)->toBe(10000 - 1999);

    Event::assertDispatchedTimes(GameSessionInventoryUpdated::class, 1);
});

test('the same cart token can buy different items later in the same shop session', function () {
    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))->assertOk();

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, [
        'items' => [['product_id' => '222', 'quantity' => 1]],
    ]))
        ->assertOk()
        ->assertExactJson([
            'credits' => 10000 - 1999 - 3000,
            'purchased' => ['blue_shirt'],
        ]);

    expect(Order::query()->count())->toBe(2)
        ->and($this->gameSession->inventory()->count())->toBe(2);
});

test('a closed shop session cannot buy', function () {
    $this->shopSession->update(['closed_at' => now()]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))->assertNotFound();

    expect(Order::query()->exists())->toBeFalse();
});

test('a shop session of an expired game session cannot buy', function () {
    $this->gameSession->update(['expires_at' => now()->subMinute()]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))->assertNotFound();

    expect(Order::query()->exists())->toBeFalse();
});

test('an expired shop session cannot buy', function () {
    $this->shopSession->update(['expires_at' => now()->subMinute()]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession))->assertNotFound();

    expect(Order::query()->exists())->toBeFalse();
});

test('a purchase without the shop session purchase token is forbidden', function () {
    $payload = cartBuyPayload($this->shopSession, ['purchase_token' => str_repeat('0', 64)]);

    $this->postJson(route('shopify.cart-buy'), $payload)->assertForbidden();

    expect(Order::query()->exists())->toBeFalse()
        ->and($this->gameSession->refresh()->credits)->toBe(10000);
});

test('an unknown shop session cannot buy', function () {
    $payload = cartBuyPayload($this->shopSession, ['shop_session_id' => fake()->uuid()]);

    $this->postJson(route('shopify.cart-buy'), $payload)->assertNotFound();
});

test('a cart purchase is validated', function (array $overrides, string $invalidField) {
    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);

    expect(Order::query()->exists())->toBeFalse();
})->with([
    'missing shop session id' => [['shop_session_id' => null], 'shop_session_id'],
    'shop session id that is not a uuid' => [['shop_session_id' => 'nope'], 'shop_session_id'],
    'missing purchase token' => [['purchase_token' => null], 'purchase_token'],
    'purchase token of the wrong length' => [['purchase_token' => 'short'], 'purchase_token'],
    'missing cart id' => [['cart_id' => null], 'cart_id'],
    'cart id that is too long' => [['cart_id' => str_repeat('a', 256)], 'cart_id'],
    'missing items' => [['items' => null], 'items'],
    'empty items' => [['items' => []], 'items'],
    'too many items' => [['items' => array_fill(0, 21, ['product_id' => '111', 'quantity' => 1])], 'items'],
    'missing product id' => [['items' => [['quantity' => 1]]], 'items.0.product_id'],
    'product id that is not numeric' => [['items' => [['product_id' => 'abc', 'quantity' => 1]]], 'items.0.product_id'],
    'quantity below one' => [['items' => [['product_id' => '111', 'quantity' => 0]]], 'items.0.quantity'],
]);

test('a game shop without its own install buys through the Shopify store named in its config', function () {
    $petShop = Shop::create(['config' => ['sprite_key' => 'pet_shop', 'shopify_domain' => 'clothes.myshopify.com']]);
    $dog = Item::create([
        'shop_id' => $petShop->id,
        'external_product_id' => '333',
        'sprite_key' => 'golden_retriever',
        'textureURL' => 'https://example.com/dog.png',
        'atlasURL' => 'https://example.com/dog.json',
        'active' => true,
        'type' => 'pet',
    ]);
    $petSession = ShopSession::create(['game_session_id' => $this->gameSession->id, 'shop_id' => $petShop->id]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, [
        'shop_session_id' => $petSession->id,
        'purchase_token' => $petSession->purchaseToken(),
        'items' => [['product_id' => '333', 'quantity' => 1]],
    ]))
        ->assertOk()
        ->assertExactJson(['credits' => 10000 - 5000, 'purchased' => ['golden_retriever']]);

    expect($this->gameSession->inventory()->pluck('items.id'))->toContain($dog->id);
});

test('a clothes session cannot buy a pet product from the shared Shopify store', function () {
    $petShop = Shop::create(['config' => ['sprite_key' => 'pet_shop', 'shopify_domain' => 'clothes.myshopify.com']]);
    cartBuyItem($petShop, 'golden_retriever', '333');

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, [
        'items' => [['product_id' => '333', 'quantity' => 1]],
    ]))
        ->assertUnprocessable()
        ->assertJson(['message' => 'One or more items in the cart are not available.']);
});

test('a game shop with no Shopify install at all cannot buy', function () {
    $lonelyShop = Shop::create(['config' => ['sprite_key' => 'arcade_shop']]);
    cartBuyItem($lonelyShop, 'arcade_hat', '444');
    $session = ShopSession::create(['game_session_id' => $this->gameSession->id, 'shop_id' => $lonelyShop->id]);

    $this->postJson(route('shopify.cart-buy'), cartBuyPayload($this->shopSession, [
        'shop_session_id' => $session->id,
        'purchase_token' => $session->purchaseToken(),
        'items' => [['product_id' => '444', 'quantity' => 1]],
    ]))->assertNotFound();
});
