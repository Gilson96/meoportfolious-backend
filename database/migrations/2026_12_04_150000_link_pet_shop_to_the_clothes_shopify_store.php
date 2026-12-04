<?php

use App\Models\Shop;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Shop::query()->where('config->sprite_key', 'pet_shop')->get()->each(function (Shop $shop): void {
            $shop->config = [
                ...$shop->config,
                'shopify_domain' => 'b1rjj1-wi.myshopify.com',
                'shop_link' => $shop->config['shop_link'] ?? 'https://b1rjj1-wi.myshopify.com/collections/pets',
            ];
            $shop->save();
        });
    }

    public function down(): void
    {
        Shop::query()->where('config->sprite_key', 'pet_shop')->get()->each(function (Shop $shop): void {
            $config = $shop->config;
            unset($config['shopify_domain']);
            $shop->config = $config;
            $shop->save();
        });
    }
};
