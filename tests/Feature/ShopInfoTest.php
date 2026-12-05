<?php

use App\Models\ShopInfo;
use Database\Seeders\ShopInfoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('shop info is keyed by sprite key', function () {
    $this->seed(ShopInfoSeeder::class);

    $this->getJson('/api/shop-info')
        ->assertOk()
        ->assertJsonCount(4)
        ->assertJsonStructure(['my_house', 'clothes_shop', 'pet_shop', 'arcade_shop'])
        ->assertJsonPath('clothes_shop.title', 'Clothes Store')
        ->assertJsonPath('clothes_shop.built.0', ['name' => 'Shopify', 'icon' => 'shopify'])
        ->assertJsonPath('clothes_shop.skills.0', 'E-commerce integration')
        ->assertJsonPath('my_house.skills', null);
});

test('shop info is empty before it is seeded', function () {
    $this->getJson('/api/shop-info')->assertOk()->assertExactJson([]);
});

test('seeding shop info twice does not duplicate rows', function () {
    $this->seed(ShopInfoSeeder::class);
    $this->seed(ShopInfoSeeder::class);

    expect(ShopInfo::query()->count())->toBe(4);
});

test('shop info only exposes the panel fields', function () {
    ShopInfo::factory()->create(['sprite_key' => 'clothes_shop']);

    $this->getJson('/api/shop-info')
        ->assertOk()
        ->assertExactJsonStructure(['clothes_shop' => ['title', 'tagline', 'pitch', 'built' => [['name', 'icon']], 'skills']]);
});
