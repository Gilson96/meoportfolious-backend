<?php

namespace App\Console\Commands;

use App\Models\Item;
use App\Models\Shop;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('shopify:link-product {shop : Sprite key of the game shop, e.g. pet_shop} {item : Sprite key of the item, e.g. golden_retriever} {productId : Numeric Shopify product id}')]
#[Description('Set the Shopify product id of an existing item, without creating items like shopify:sync-products does')]
class LinkShopifyProduct extends Command
{
    public function handle(): int
    {
        $productId = (string) $this->argument('productId');

        if (preg_match('/^\d+$/', $productId) !== 1) {
            $this->error('The product id must be the numeric Shopify product id.');

            return self::FAILURE;
        }

        $shop = Shop::query()->where('config->sprite_key', $this->argument('shop'))->first();

        if ($shop === null) {
            $this->error("No game shop with the sprite key \"{$this->argument('shop')}\".");

            return self::FAILURE;
        }

        $item = Item::query()->where('shop_id', $shop->id)->where('sprite_key', $this->argument('item'))->first();

        if ($item === null) {
            $this->error("The shop has no item with the sprite key \"{$this->argument('item')}\".");

            return self::FAILURE;
        }

        $item->update(['external_product_id' => $productId]);

        $this->info("Item {$item->sprite_key} of {$this->argument('shop')} now sells Shopify product {$productId}.");

        return self::SUCCESS;
    }
}
