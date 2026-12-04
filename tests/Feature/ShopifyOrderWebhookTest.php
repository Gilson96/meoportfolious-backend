<?php

use App\Events\GameSessionInventoryUpdated;
use App\Jobs\ProcessShopifyWebhookJob;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use App\Models\ShopSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.shopify.secret' => 'test-secret']);

    $this->shop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    ShopifyInstall::factory()->for($this->shop)->create(['shop_domain' => 'shoes.myshopify.com']);

    $this->gameSession = GameSession::create(['credits' => GameSession::INITIAL_CREDITS, 'expires_at' => now()->addHour()]);
    $this->shopSession = ShopSession::create(['game_session_id' => $this->gameSession->id, 'shop_id' => $this->shop->id]);

    $this->sneakers = Item::create([
        'shop_id' => $this->shop->id,
        'external_product_id' => '808950810',
        'sprite_key' => 'red_sneakers',
        'textureURL' => 'https://example.com/red_sneakers.png',
        'atlasURL' => 'https://example.com/red_sneakers.json',
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function shopifyOrderPayload(array $overrides = []): array
{
    return [
        'id' => 820982911946154508,
        'order_number' => 1001,
        'created_at' => '2026-11-14T10:00:00-05:00',
        'total_price' => '199.99',
        'email' => 'customer@example.com',
        'note_attributes' => [],
        'line_items' => [
            ['variant_id' => 808950810, 'title' => 'Red Sneakers', 'quantity' => 1],
        ],
        ...$overrides,
    ];
}

test('an order from a game shop session is recorded and its items are added to the game session inventory', function () {
    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $this->shopSession->id]],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    $order = Order::query()->sole();

    expect($order->external_order_id)->toBe('820982911946154508')
        ->and($order->shop_id)->toBe($this->shop->id)
        ->and($order->game_session_id)->toBe($this->gameSession->id)
        ->and($order->shop_session_id)->toBe($this->shopSession->id)
        ->and($order->total)->toBe(19999)
        ->and($order->payload)->not->toHaveKey('email')
        ->and($this->gameSession->inventory()->pluck('items.id')->all())->toBe([$this->sneakers->id]);
});

test('a recorded order broadcasts the game session credits and inventory on its channel', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $this->shopSession->id]],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    Event::assertDispatched(GameSessionInventoryUpdated::class, function (GameSessionInventoryUpdated $event): bool {
        $broadcast = $event->broadcastWith();

        return $event->broadcastOn()[0]->name === 'game-session.'.$this->gameSession->id
            && $broadcast['credits'] === -18999
            && $broadcast['inventory']->pluck('id')->all() === [$this->sneakers->id];
    });
});

test('a line item without a known variant is matched to an item by its title as the sprite key', function () {
    $hat = Item::create([
        'shop_id' => $this->shop->id,
        'sprite_key' => 'blue_hat',
        'textureURL' => 'https://example.com/blue_hat.png',
        'atlasURL' => 'https://example.com/blue_hat.json',
    ]);

    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $this->shopSession->id]],
        'line_items' => [['variant_id' => 1, 'title' => 'Blue Hat', 'quantity' => 1]],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    expect($this->gameSession->inventory()->pluck('items.id')->all())->toBe([$hat->id]);
});

test('a retried order webhook does not record the order twice', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $this->shopSession->id]],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))->assertNoContent();
    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))->assertNoContent();

    expect(Order::query()->count())->toBe(1)
        ->and($this->gameSession->inventory()->count())->toBe(1)
        ->and($this->gameSession->fresh()->credits)->toBe(-18999);

    Event::assertDispatchedTimes(GameSessionInventoryUpdated::class, 1);
});

test('an order without a game shop session is skipped', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $payload = shopifyOrderPayload();

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    expect(Order::query()->exists())->toBeFalse()
        ->and($this->gameSession->inventory()->exists())->toBeFalse();

    Event::assertNotDispatched(GameSessionInventoryUpdated::class);
});

test('an order whose line item matches no item from the shop is skipped', function () {
    Event::fake([GameSessionInventoryUpdated::class]);

    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $this->shopSession->id]],
        'line_items' => [['variant_id' => 1, 'title' => 'Unknown Hat', 'quantity' => 1]],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    expect(Order::query()->exists())->toBeFalse()
        ->and($this->gameSession->inventory()->exists())->toBeFalse()
        ->and($this->gameSession->fresh()->credits)->toBe(GameSession::INITIAL_CREDITS);

    Event::assertNotDispatched(GameSessionInventoryUpdated::class);
});

test('an order without line items is skipped', function () {
    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $this->shopSession->id]],
        'line_items' => [],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    expect(Order::query()->exists())->toBeFalse();
});

test('an order naming a shop session from another shop is skipped', function () {
    $otherShop = Shop::create(['config' => ['sprite_key' => 'hats_shop']]);
    $otherShopSession = ShopSession::create(['game_session_id' => $this->gameSession->id, 'shop_id' => $otherShop->id]);

    $payload = shopifyOrderPayload([
        'note_attributes' => [['name' => 'shop_session_id', 'value' => $otherShopSession->id]],
    ]);

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com'))
        ->assertNoContent();

    expect(Order::query()->exists())->toBeFalse();
});

test('the order webhook is rejected with an invalid hmac', function () {
    Queue::fake();

    $payload = shopifyOrderPayload();

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'shoes.myshopify.com', 'wrong-secret'))
        ->assertForbidden();

    Queue::assertNothingPushed();
});

test('the order webhook returns not found for a shop without an install', function () {
    Queue::fake();

    $payload = shopifyOrderPayload();

    $this->postJson(route('shopify.order_create'), $payload, shopifyWebhookHeaders($payload, 'unknown.myshopify.com'))
        ->assertNotFound();

    Queue::assertNotPushed(ProcessShopifyWebhookJob::class);
});
