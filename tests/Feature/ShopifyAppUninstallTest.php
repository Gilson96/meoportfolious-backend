<?php

use App\Models\ShopifyInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.shopify.secret' => 'test-secret']);
});

test('the app uninstalled webhook deletes the shop install', function () {
    ShopifyInstall::factory()->create(['shop_domain' => 'example-store.myshopify.com']);
    $otherInstall = ShopifyInstall::factory()->create(['shop_domain' => 'other-store.myshopify.com']);

    $payload = ['id' => 1, 'domain' => 'example-store.myshopify.com'];

    $this->postJson(route('shopify.app_uninstalled'), $payload, shopifyWebhookHeaders($payload, 'example-store.myshopify.com'))
        ->assertNoContent();

    expect(ShopifyInstall::query()->where('shop_domain', 'example-store.myshopify.com')->exists())->toBeFalse()
        ->and($otherInstall->fresh())->not->toBeNull();
});

test('the app uninstalled webhook is rejected with an invalid hmac', function () {
    ShopifyInstall::factory()->create(['shop_domain' => 'example-store.myshopify.com']);

    $payload = ['id' => 1, 'domain' => 'example-store.myshopify.com'];

    $this->postJson(route('shopify.app_uninstalled'), $payload, shopifyWebhookHeaders($payload, 'example-store.myshopify.com', 'wrong-secret'))
        ->assertForbidden();

    expect(ShopifyInstall::query()->where('shop_domain', 'example-store.myshopify.com')->exists())->toBeTrue();
});
