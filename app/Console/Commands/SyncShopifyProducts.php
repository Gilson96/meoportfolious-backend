<?php

namespace App\Console\Commands;

use App\Http\Controllers\ShopifyActionsController;
use App\Models\Item;
use App\Models\ShopifyInstall;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

#[Signature('shopify:sync-products {--shopDomain=}')]
#[Description('Fetch products from Shopify and sync them into items')]
class SyncShopifyProducts extends Command
{
    private const ASSETS_DIRECTORY = 'meoportfolious-assets/Items';

    public function handle(ShopifyActionsController $shopifyActions): int
    {
        $shopDomain = $this->option('shopDomain');

        $install = ShopifyInstall::query()->where('shop_domain', '=', $shopDomain)->first();

        if ($install === null) {
            $this->error('No Shopify install found.');

            return self::FAILURE;
        }

        $products = $shopifyActions->getProducts($install->shop_domain);

        if ($products === null) {
            $this->error("Could not fetch products for {$install->shop_domain}, check logs.");

            return self::FAILURE;
        }

        $createdCount = $this->syncItems($install->shop_id, $products);

        $this->info("Created {$createdCount} new items from ".count($products)." products for {$install->shop_domain}.");

        return self::SUCCESS;
    }

    /**
     * Creates an inactive item for every product the shop does not have an item for yet,
     * and fills in the variant id of existing items that do not have one.
     *
     * @param  array<int, array{id: string, title: string, variants?: array{nodes: array<int, array{id: string}>}, featuredMedia: array{image?: array{url: string, width: int, height: int}}|null}>  $products
     */
    private function syncItems(int $shopId, array $products): int
    {
        $createdCount = 0;

        foreach ($products as $product) {
            $assetName = Str::slug($product['title'], '_');
            $variantId = $this->variantId($product);

            $item = Item::query()
                ->where('shop_id', '=', $shopId)
                ->where('sprite_key', '=', $assetName)
                ->first();

            if ($item !== null) {
                if ($item->external_variant_id === null && $variantId !== null) {
                    $item->update(['external_variant_id' => $variantId]);
                }

                continue;
            }

            $image = data_get($product, 'featuredMedia.image');

            if ($image === null) {
                $this->warn("Skipped \"{$product['title']}\": it has no featured image.");

                continue;
            }

            $textureURL = $this->downloadTexture($image['url'], $assetName);

            if ($textureURL === null) {
                $this->warn("Skipped \"{$product['title']}\": its image could not be downloaded.");

                continue;
            }

            Item::create([
                'shop_id' => $shopId,
                'external_variant_id' => $variantId,
                'sprite_key' => $assetName,
                'textureURL' => $textureURL,
                'atlasURL' => $this->createAtlasJson($assetName, $image['width'], $image['height']),
                'active' => false,
            ]);

            $createdCount++;
        }

        return $createdCount;
    }

    /**
     * The numeric id of the product's first variant, taken from its Shopify gid.
     */
    private function variantId(array $product): ?string
    {
        $gid = data_get($product, 'variants.nodes.0.id');

        return $gid === null ? null : Str::afterLast($gid, '/');
    }

    private function downloadTexture(string $imageURL, string $assetName): ?string
    {
        try {
            $response = Http::get($imageURL);
        } catch (ConnectionException) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        // This extracts the file extension from the path part of $imageURL.
        // If there’s no extension, it defaults to 'png'.
        $extension = pathinfo((string) parse_url($imageURL, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'png';

        return $this->writeAsset("{$assetName}.{$extension}", $response->body());
    }

    private function createAtlasJson(string $assetName, int $width, int $height): string
    {
        $atlas = [
            'frames' => [
                [
                    'filename' => $assetName,
                    'frame' => ['w' => $width, 'h' => $height, 'x' => 0, 'y' => 0],
                    'anchor' => ['x' => 0.5, 'y' => 0.5],
                ],
            ],
        ];

        return $this->writeAsset("{$assetName}_atlas.json", json_encode($atlas, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Saves the file to the public assets directory and returns its URL path.
     */
    private function writeAsset(string $fileName, string $contents): string
    {
        File::ensureDirectoryExists(public_path(self::ASSETS_DIRECTORY));
        File::put(public_path(self::ASSETS_DIRECTORY."/{$fileName}"), $contents);

        return '/'.self::ASSETS_DIRECTORY."/{$fileName}";
    }
}
