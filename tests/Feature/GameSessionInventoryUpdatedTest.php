<?php

use App\Events\GameSessionInventoryUpdated;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the broadcast inventory includes the shop of each item', function () {
    $shop = Shop::create(['config' => ['sprite_key' => 'pet_shop', 'provider' => 'bigcommerce']]);
    $pet = Item::create([
        'shop_id' => $shop->id,
        'sprite_key' => 'golden_retriever',
        'textureURL' => '/golden_retriever.png',
        'atlasURL' => '/golden_retriever_atlas.json',
        'type' => 'pet',
    ]);
    $gameSession = GameSession::create(['credits' => GameSession::INITIAL_CREDITS, 'expires_at' => now()->addHour()]);
    $gameSession->inventory()->attach($pet);

    $payload = (new GameSessionInventoryUpdated($gameSession))->broadcastWith();

    expect($payload['inventory'][0]->shop->config['sprite_key'])->toBe('pet_shop')
        ->and($payload['inventory'][0]->type)->toBe('pet');
});
