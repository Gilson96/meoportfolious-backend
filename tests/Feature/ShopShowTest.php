<?php

use App\Models\Item;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('show returns the shop with its items and their type', function () {
    $shop = Shop::create(['config' => ['provider' => 'shopify']]);

    Item::create([
        'shop_id' => $shop->id,
        'sprite_key' => 'snake_cartridge',
        'textureURL' => 'https://example.com/snake.png',
        'atlasURL' => 'https://example.com/snake.json',
        'type' => 'cartridge',
    ]);

    $this->getJson('/api/shop/'.$shop->id)
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.sprite_key', 'snake_cartridge')
        ->assertJsonPath('items.0.type', 'cartridge');
});
