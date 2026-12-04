<?php

use App\Models\Item;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->petShop = Shop::create(['config' => ['sprite_key' => 'pet_shop']]);
    $this->dog = Item::create([
        'shop_id' => $this->petShop->id,
        'external_product_id' => null,
        'sprite_key' => 'golden_retriever',
        'textureURL' => 'https://example.com/dog.png',
        'atlasURL' => 'https://example.com/dog.json',
        'active' => true,
        'type' => 'pet',
    ]);
});

test('it sets the product id of the named item', function () {
    $this->artisan('shopify:link-product', ['shop' => 'pet_shop', 'item' => 'golden_retriever', 'productId' => '9876543210'])
        ->assertSuccessful();

    expect($this->dog->fresh()->external_product_id)->toBe('9876543210');
});

test('it refuses a product id that is not numeric', function () {
    $this->artisan('shopify:link-product', ['shop' => 'pet_shop', 'item' => 'golden_retriever', 'productId' => 'gid://shopify/Product/1'])
        ->assertFailed();

    expect($this->dog->fresh()->external_product_id)->toBeNull();
});

test('it fails for an unknown shop or item and creates nothing', function () {
    $this->artisan('shopify:link-product', ['shop' => 'nope', 'item' => 'golden_retriever', 'productId' => '1'])->assertFailed();
    $this->artisan('shopify:link-product', ['shop' => 'pet_shop', 'item' => 'nope', 'productId' => '1'])->assertFailed();

    expect(Item::query()->count())->toBe(1);
});
