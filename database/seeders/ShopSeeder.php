<?php

namespace Database\Seeders;

use App\Models\Shop;
use Illuminate\Database\Seeder;

class ShopSeeder extends Seeder
{
    /**
     * Seed the shops. Created in id order so auto-increment yields 1, 2, 3 and 4.
     */
    public function run(): void
    {
        $assetsUrl = config('app.assets_url');

        Shop::create([
            'config' => [
                'sprite_key' => 'my_house',
                'textureURL' => $assetsUrl.'/Shop/my_house.png',
                'atlasURL' => $assetsUrl.'/Shop/my_house.atlas.json',
                'provider' => 'react',
                'shop_link' => 'https://wheretoknowaboutme.netlify.app/',
                'position' => ['x' => 550, 'y' => 200],
            ],
        ]);

        $clothesShop = Shop::create([
            'config' => [
                'sprite_key' => 'clothes_shop',
                'textureURL' => $assetsUrl.'/Shop/clothes_shop.png',
                'atlasURL' => $assetsUrl.'/Shop/clothes_shop_atlas.json',
                'provider' => 'shopify',
                'shop_link' => 'https://b1rjj1-wi.myshopify.com/',
                'position' => ['x' => 180, 'y' => 160],
            ],
        ]);

        $outfitSlugs = [
            'casual_hoodie_set',
            'summer_dress_set',
            'winter_coat_set',
            'sporty_tracksuit_set',
            'formal_suit_set',
            'denim_set',
            'rain_gear_set',
            'festival_set',
        ];

        foreach ($outfitSlugs as $outfitSlug) {
            $clothesShop->items()->create([
                'external_product_id' => null,
                'sprite_key' => $outfitSlug,
                'textureURL' => "{$assetsUrl}/Player/{$outfitSlug}.png",
                'atlasURL' => "{$assetsUrl}/Player/{$outfitSlug}_atlas.json",
                'active' => true,
            ]);
        }

        Shop::create([
            'config' => [
                'sprite_key' => 'arcade_shop',
                'textureURL' => $assetsUrl.'/Shop/arcade_shop.png',
                'atlasURL' => $assetsUrl.'/Shop/arcade_shop_atlas.json',
                'provider' => 'shopify',
                'shop_link' => null,
                'position' => ['x' => 840, 'y' => 220],
            ],
        ]);

        $petShop = Shop::create([
            'config' => [
                'sprite_key' => 'pet_shop',
                'textureURL' => $assetsUrl.'/Shop/pet_shop.png',
                'atlasURL' => $assetsUrl.'/Shop/pet_shop_atlas.json',
                'provider' => 'shopify',
                // Sells through the clothes store's Shopify install, from its pets collection.
                'shopify_domain' => 'b1rjj1-wi.myshopify.com',
                'shop_link' => 'https://b1rjj1-wi.myshopify.com/collections/pets',
                'position' => ['x' => 118, 'y' => 475],
            ],
        ]);

        // Its sprite_key is the slug of the Shopify product name: the order handler matches on it.
        $petShop->items()->create([
            'external_product_id' => null,
            'sprite_key' => 'golden_retriever',
            'textureURL' => $assetsUrl.'/Pet/golden_retriever.png',
            'atlasURL' => $assetsUrl.'/Pet/golden_retriever_atlas.json',
            'active' => true,
            'type' => 'pet',
        ]);
    }
}
