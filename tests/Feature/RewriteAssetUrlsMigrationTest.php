<?php

use App\Models\Item;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function runRewriteAssetUrlsMigration(): void
{
    $migration = require glob(database_path('migrations/*_rewrite_asset_urls_to_hosted_assets.php'))[0];
    $migration->up();
}

test('hosted relative asset paths are rewritten to absolute urls', function () {
    config(['app.assets_url' => 'https://assets.example.test']);

    $shop = Shop::create(['config' => [
        'sprite_key' => 'pet_shop',
        'textureURL' => '/meoportfolious-assets/Items/pet_shop.png',
        'atlasURL' => '/meoportfolious-assets/Items/pet_shop_atlas.json',
    ]]);
    $outfit = Item::create([
        'shop_id' => $shop->id,
        'sprite_key' => 'denim_set',
        'textureURL' => '/meoportfolious-assets/assets/player/outfits/denim_set.png',
        'atlasURL' => '/meoportfolious-assets/assets/player/outfits/denim_set.json',
    ]);

    runRewriteAssetUrlsMigration();

    expect($shop->fresh()->config['textureURL'])->toBe('https://assets.example.test/Shop/pet_shop.png')
        ->and($shop->fresh()->config['atlasURL'])->toBe('https://assets.example.test/Shop/pet_shop_atlas.json')
        ->and($outfit->fresh()->textureURL)->toBe('https://assets.example.test/Player/denim_set.png')
        ->and($outfit->fresh()->atlasURL)->toBe('https://assets.example.test/Player/denim_set_atlas.json');
});

test('paths that are not hosted are left untouched', function () {
    $item = Item::create([
        'sprite_key' => 'red_hat',
        'textureURL' => '/meoportfolious-assets/Items/red_hat.png',
        'atlasURL' => '/meoportfolious-assets/Items/red_hat_atlas.json',
    ]);

    runRewriteAssetUrlsMigration();

    expect($item->fresh()->textureURL)->toBe('/meoportfolious-assets/Items/red_hat.png')
        ->and($item->fresh()->atlasURL)->toBe('/meoportfolious-assets/Items/red_hat_atlas.json');
});
