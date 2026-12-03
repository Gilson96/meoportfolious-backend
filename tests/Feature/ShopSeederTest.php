<?php

use App\Models\Item;
use App\Models\Shop;
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('seeded shops and items point at the configured assets url', function () {
    config(['app.assets_url' => 'https://assets.example.test']);

    $this->seed(ShopSeeder::class);

    $urls = Shop::all()->flatMap(fn (Shop $shop) => [$shop->config['textureURL'], $shop->config['atlasURL']])
        ->merge(Item::all()->flatMap(fn (Item $item) => [$item->textureURL, $item->atlasURL]));

    expect($urls)->not->toBeEmpty()
        ->each->toStartWith('https://assets.example.test/');
});

test('the seeder no longer creates the blue outfit item', function () {
    $this->seed(ShopSeeder::class);

    expect(Item::where('sprite_key', 'Blue Outfit')->exists())->toBeFalse();
});

test('the database seeder runs without dev-only factories and seeds the player item', function () {
    config(['app.assets_url' => 'https://assets.example.test']);

    $this->seed();

    expect(Item::find(1)->textureURL)->toBe('https://assets.example.test/Player/player.png')
        ->and(Item::find(1)->atlasURL)->toBe('https://assets.example.test/Player/player_atlas.json')
        ->and(Shop::count())->toBe(4);
});
