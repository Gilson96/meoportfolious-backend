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
        Shop::create([
            'config' => [
                'sprite_key' => 'my_house',
                'textureURL' => '/meoportfolious-assets/Items/my_house.png',
                'atlasURL' => '/meoportfolious-assets/Items/my_house.atlas.json',
                'provider' => 'react',
                'shop_link' => 'https://wheretoknowaboutme.netlify.app/',
                'password' => null,
                'position' => ['x' => 550, 'y' => 120],
            ],
        ]);

        $clothesShop = Shop::create([
            'config' => [
                'sprite_key' => 'clothes_shop',
                'textureURL' => '/meoportfolious-assets/Items/clothes_shop.png',
                'atlasURL' => '/meoportfolious-assets/Items/clothes_shop_atlas.json',
                'provider' => 'shopify',
                'shop_link' => 'https://b1rjj1-wi.myshopify.com/',
                'password' => 'lunaus',
                'position' => ['x' => 180, 'y' => 150],
            ],
        ]);

        // The player in a blue outfit, sold in the clothes shop. Its sprite_key must equal the
        // Shopify product title: the order webhook matches the line item title against it.
        // Same frames as the player, so it reuses the player's atlas layout.
        $clothesShop->items()->create([
            'external_variant_id' => null,
            'sprite_key' => 'Blue Outfit',
            'textureURL' => '/meoportfolious-assets/Items/player_blue.png',
            'atlasURL' => '/meoportfolious-assets/Items/player_blue_atlas.json',
            'active' => true,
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
                'external_variant_id' => null,
                'sprite_key' => $outfitSlug,
                'textureURL' => "/meoportfolious-assets/assets/player/outfits/{$outfitSlug}.png",
                'atlasURL' => "/meoportfolious-assets/assets/player/outfits/{$outfitSlug}.json",
                'active' => true,
            ]);
        }

        Shop::create([
            'config' => [
                'sprite_key' => 'arcade_shop',
                'textureURL' => '/meoportfolious-assets/Items/arcade_shop.png',
                'atlasURL' => '/meoportfolious-assets/Items/arcade_shop_atlas.json',
                'provider' => 'woocommerce',
                'shop_link' => null,
                'password' => null,
                'position' => ['x' => 840, 'y' => 200],
            ],
        ]);

        $petShop = Shop::create([
            'config' => [
                'sprite_key' => 'pet_shop',
                'textureURL' => '/meoportfolious-assets/Items/pet_shop.png',
                'atlasURL' => '/meoportfolious-assets/Items/pet_shop_atlas.json',
                'provider' => 'bigcommerce',
                'shop_link' => null,
                'password' => null,
                'position' => ['x' => 550, 'y' => 450],
            ],
        ]);

        // Its sprite_key is the slug of the BigCommerce product name: the order handler matches on it.
        $petShop->items()->create([
            'external_variant_id' => null,
            'sprite_key' => 'golden_retriever',
            'textureURL' => '/meoportfolious-assets/Items/golden_retriever.png',
            'atlasURL' => '/meoportfolious-assets/Items/golden_retriever_atlas.json',
            'active' => true,
            'type' => 'pet',
        ]);
    }
}
