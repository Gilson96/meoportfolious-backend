<?php

use App\Models\Item;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->publicPath = sys_get_temp_dir().'/sync-shopify-products-'.uniqid();
    $this->app->usePublicPath($this->publicPath);

    $this->shop = Shop::create(['config' => ['sprite_key' => 'clothes_shop']]);
    ShopifyInstall::factory()->for($this->shop)->create(['shop_domain' => 'clothes.myshopify.com']);
});

afterEach(function () {
    File::deleteDirectory($this->publicPath);
});

/**
 * @return array{data: array{products: array{nodes: array<int, array<string, mixed>>}}}
 */
function productsPage(array $products): array
{
    return ['data' => ['products' => ['nodes' => $products]]];
}

function variantIdFor(string $title): string
{
    return (string) crc32($title.' variant');
}

/**
 * @return array{id: string, title: string, variants: array{nodes: array<int, array{id: string}>}, featuredMedia: array{image: array{url: string, width: int, height: int}}}
 */
function productWithImage(string $title, string $imageURL): array
{
    return [
        'id' => 'gid://shopify/Product/'.crc32($title),
        'title' => $title,
        'variants' => ['nodes' => [['id' => 'gid://shopify/ProductVariant/'.variantIdFor($title)]]],
        'featuredMedia' => ['image' => ['url' => $imageURL, 'width' => 128, 'height' => 96]],
    ];
}

test('it creates an inactive item with a downloaded texture and a generated atlas for a new product', function () {
    Http::fake([
        'clothes.myshopify.com/*' => Http::response(productsPage([
            productWithImage('Red Hat', 'https://cdn.shopify.com/files/red-hat.png?v=1'),
        ])),
        'cdn.shopify.com/*' => Http::response('png-bytes'),
    ]);

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])->assertSuccessful();

    $item = Item::query()->sole();

    expect($item->shop_id)->toBe($this->shop->id)
        ->and($item->sprite_key)->toBe('red_hat')
        ->and($item->external_variant_id)->toBe(variantIdFor('Red Hat'))
        ->and($item->textureURL)->toBe('/meoportfolious-assets/Items/red_hat.png')
        ->and($item->atlasURL)->toBe('/meoportfolious-assets/Items/red_hat_atlas.json')
        ->and($item->active)->toBeFalse()
        ->and(File::get($this->publicPath.'/meoportfolious-assets/Items/red_hat.png'))->toBe('png-bytes')
        ->and(json_decode(File::get($this->publicPath.'/meoportfolious-assets/Items/red_hat_atlas.json'), true))->toBe([
            'frames' => [[
                'filename' => 'red_hat',
                'frame' => ['w' => 128, 'h' => 96, 'x' => 0, 'y' => 0],
                'anchor' => ['x' => 0.5, 'y' => 0.5],
            ]],
        ]);
});

test('it leaves existing items untouched except for filling in a missing variant id', function () {
    $existingItem = $this->shop->items()->create([
        'sprite_key' => 'blue_outfit',
        'textureURL' => '/meoportfolious-assets/Items/player_blue.png',
        'atlasURL' => '/meoportfolious-assets/Items/player_blue_atlas.json',
        'active' => true,
    ]);

    Http::fake([
        'clothes.myshopify.com/*' => Http::response(productsPage([
            productWithImage('Blue Outfit', 'https://cdn.shopify.com/files/blue-outfit.png'),
        ])),
    ]);

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])->assertSuccessful();

    expect(Item::query()->sole()->only(['id', 'external_variant_id', 'textureURL', 'atlasURL', 'active']))->toBe([
        'id' => $existingItem->id,
        'external_variant_id' => variantIdFor('Blue Outfit'),
        'textureURL' => '/meoportfolious-assets/Items/player_blue.png',
        'atlasURL' => '/meoportfolious-assets/Items/player_blue_atlas.json',
        'active' => true,
    ]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'cdn.shopify.com'));
});

test('it does not change the variant id of an existing item that already has one', function () {
    $this->shop->items()->create([
        'external_variant_id' => '999',
        'sprite_key' => 'blue_outfit',
        'textureURL' => '/meoportfolious-assets/Items/player_blue.png',
        'atlasURL' => '/meoportfolious-assets/Items/player_blue_atlas.json',
        'active' => true,
    ]);

    Http::fake([
        'clothes.myshopify.com/*' => Http::response(productsPage([
            productWithImage('Blue Outfit', 'https://cdn.shopify.com/files/blue-outfit.png'),
        ])),
    ]);

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])->assertSuccessful();

    expect(Item::query()->sole()->external_variant_id)->toBe('999');
});

test('it skips products without a featured image or whose image fails to download', function () {
    Http::fake([
        'clothes.myshopify.com/*' => Http::response(productsPage([
            ['id' => 'gid://shopify/Product/1', 'title' => 'No Image', 'featuredMedia' => null],
            productWithImage('Broken Image', 'https://cdn.shopify.com/files/broken.png'),
        ])),
        'cdn.shopify.com/*' => Http::response('Not Found', 404),
    ]);

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])
        ->expectsOutputToContain('Skipped "No Image": it has no featured image.')
        ->expectsOutputToContain('Skipped "Broken Image": its image could not be downloaded.')
        ->assertSuccessful();

    expect(Item::query()->count())->toBe(0);
});

test('it does not create duplicates when run twice', function () {
    Http::fake([
        'clothes.myshopify.com/*' => Http::response(productsPage([
            productWithImage('Red Hat', 'https://cdn.shopify.com/files/red-hat.png'),
        ])),
        'cdn.shopify.com/*' => Http::response('png-bytes'),
    ]);

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])->assertSuccessful();
    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])->assertSuccessful();

    expect(Item::query()->count())->toBe(1);
});

test('it fails when the shop has no install', function () {
    Http::fake();

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'unknown.myshopify.com'])
        ->expectsOutput('No Shopify install found.')
        ->assertFailed();

    Http::assertNothingSent();
});

test('it fails when shopify returns errors', function () {
    Http::fake([
        'clothes.myshopify.com/*' => Http::response(['errors' => [['message' => 'Access denied for products field.']]]),
    ]);

    $this->artisan('shopify:sync-products', ['--shopDomain' => 'clothes.myshopify.com'])
        ->expectsOutput('Could not fetch products for clothes.myshopify.com, check logs.')
        ->assertFailed();

    expect(Item::query()->count())->toBe(0);
});
