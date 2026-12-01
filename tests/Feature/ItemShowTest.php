<?php

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('show returns the item with its type', function () {
    $item = Item::create([
        'sprite_key' => 'snake_cartridge',
        'textureURL' => 'https://example.com/snake.png',
        'atlasURL' => 'https://example.com/snake.json',
        'type' => 'cartridge',
    ]);

    $this->getJson('/api/item/'.$item->id)
        ->assertOk()
        ->assertJsonPath('id', $item->id)
        ->assertJsonPath('type', 'cartridge');
});

test('items default to the outfit type', function () {
    $item = Item::create([
        'sprite_key' => 'hat',
        'textureURL' => 'https://example.com/hat.png',
        'atlasURL' => 'https://example.com/hat.json',
    ]);

    $this->getJson('/api/item/'.$item->id)
        ->assertOk()
        ->assertJsonPath('type', 'outfit');
});
