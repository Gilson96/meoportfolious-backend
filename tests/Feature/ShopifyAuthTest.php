<?php

use App\Http\Controllers\ShopifyController;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.shopify.client_id' => 'test-client-id',
        'services.shopify.secret' => 'test-secret',
    ]);
});

/**
 * @param  array<string, string>  $params
 * @return array<string, string>
 */
function signShopifyParams(array $params): array
{
    $message = collect($params)
        ->sortKeys()
        ->map(fn ($value, $key) => $key.'='.str_replace(['%', '&'], ['%25', '%26'], $value))
        ->implode('&');

    return [...$params, 'hmac' => hash_hmac('sha256', $message, 'test-secret')];
}

test('install redirects to the shop authorize page with a state nonce', function () {
    $response = $this->get('/shopify/auth?'.http_build_query(signShopifyParams([
        'shop' => 'example-store.myshopify.com',
        'timestamp' => '1700000000',
    ])));

    $response->assertRedirectContains('https://example-store.myshopify.com/admin/oauth/authorize?');

    $query = [];
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query)
        ->toHaveKeys(['client_id', 'scope', 'redirect_uri', 'state'])
        ->and($query['client_id'])->toBe('test-client-id')
        ->and(Cache::get(ShopifyController::STATE_CACHE_PREFIX.$query['state']))->toBe('example-store.myshopify.com');
});

test('install shows the welcome page when the shop is already installed', function () {
    ShopifyInstall::factory()->create(['shop_domain' => 'shoes.myshopify.com']);

    Http::fake();

    $this->get('/shopify/auth?'.http_build_query(signShopifyParams([
        'shop' => 'shoes.myshopify.com',
        'timestamp' => '1700000000',
    ])))
        ->assertOk()
        ->assertViewIs('welcome')
        ->assertViewHas('shopDomain', 'shoes.myshopify.com')
        ->assertSee('shoes.myshopify.com');

    Http::assertNothingSent();
});

test('install rejects a request with a bad signature', function () {
    $params = signShopifyParams(['shop' => 'example-store.myshopify.com', 'timestamp' => '1700000000']);
    $params['hmac'] = 'tampered';

    $this->get('/shopify/auth?'.http_build_query($params))->assertForbidden();
});

test('install rejects a shop that is not a myshopify domain', function () {
    $this->get('/shopify/auth?'.http_build_query(signShopifyParams([
        'shop' => 'evil.example.com',
        'timestamp' => '1700000000',
    ])))->assertForbidden();
});

test('callback exchanges the code and stores the install with an encrypted token', function () {
    Http::fake([
        'example-store.myshopify.com/admin/oauth/access_token' => Http::response([
            'access_token' => 'shpat_plaintext_token',
            'scope' => 'read_products,write_products',
            'expires_in' => 3600,
            'refresh_token' => 'shprt_refresh_token',
            'refresh_token_expires_in' => 7776000,
        ]),
    ]);

    Cache::put(ShopifyController::STATE_CACHE_PREFIX.'expected-state', 'example-store.myshopify.com');

    $this->get('/shopify/auth-redirect?'.http_build_query(signShopifyParams([
        'shop' => 'example-store.myshopify.com',
        'code' => 'auth-code',
        'state' => 'expected-state',
        'timestamp' => '1700000000',
    ])))->assertRedirect('https://example-store.myshopify.com/admin/apps/test-client-id');

    Http::assertSent(fn ($request) => $request->url() === 'https://example-store.myshopify.com/admin/oauth/access_token'
        && $request['code'] === 'auth-code'
        && (string) $request['expiring'] === '1'
        && $request['client_secret'] === 'test-secret');

    $install = ShopifyInstall::where('shop_domain', 'example-store.myshopify.com')->sole();

    expect($install->refresh_token)->toBe('shprt_refresh_token')
        ->and($install->access_token_expires_at->isFuture())->toBeTrue()
        ->and($install->refresh_token_expires_at->isFuture())->toBeTrue()
        ->and($install->access_token)->toBe('shpat_plaintext_token')
        ->and($install->scopes)->toBe('read_products,write_products')
        ->and(DB::table('shopify_installs')->value('access_token'))->not->toBe('shpat_plaintext_token');
});

test('callback associates the install with the shop whose sprite key matches the domain', function () {
    Http::fake([
        'clothes-7kwlamyy.myshopify.com/admin/oauth/access_token' => Http::response([
            'access_token' => 'shpat_plaintext_token',
            'scope' => 'read_products',
        ]),
    ]);

    $shoesShop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    $clothesShop = Shop::create(['config' => [
        'sprite_key' => 'clothes_shop',
        'provider' => 'shopify',
        'shop_link' => 'https://old-store.myshopify.com/',
    ]]);

    Cache::put(ShopifyController::STATE_CACHE_PREFIX.'expected-state', 'clothes-7kwlamyy.myshopify.com');

    $this->get('/shopify/auth-redirect?'.http_build_query(signShopifyParams([
        'shop' => 'clothes-7kwlamyy.myshopify.com',
        'code' => 'auth-code',
        'state' => 'expected-state',
        'timestamp' => '1700000000',
    ])))->assertRedirect();

    expect(ShopifyInstall::where('shop_domain', 'clothes-7kwlamyy.myshopify.com')->sole()->shop_id)
        ->toBe($clothesShop->id)
        ->and($clothesShop->fresh()->config)->toBe([
            'sprite_key' => 'clothes_shop',
            'provider' => 'shopify',
            'shop_link' => 'https://clothes-7kwlamyy.myshopify.com/',
        ])
        ->and($shoesShop->fresh()->config)->toBe(['sprite_key' => 'shoes_shop']);
});

test('callback sets the shop link when the matched shop has none', function () {
    Http::fake([
        'clothes-7kwlamyy.myshopify.com/admin/oauth/access_token' => Http::response([
            'access_token' => 'shpat_plaintext_token',
            'scope' => 'read_products',
        ]),
    ]);

    $clothesShop = Shop::create(['config' => ['sprite_key' => 'clothes_shop']]);

    Cache::put(ShopifyController::STATE_CACHE_PREFIX.'expected-state', 'clothes-7kwlamyy.myshopify.com');

    $this->get('/shopify/auth-redirect?'.http_build_query(signShopifyParams([
        'shop' => 'clothes-7kwlamyy.myshopify.com',
        'code' => 'auth-code',
        'state' => 'expected-state',
        'timestamp' => '1700000000',
    ])))->assertRedirect();

    expect($clothesShop->fresh()->config['shop_link'])->toBe('https://clothes-7kwlamyy.myshopify.com/');
});

test('callback leaves the install unassociated when no shop matches the domain', function () {
    Http::fake([
        'example-store.myshopify.com/admin/oauth/access_token' => Http::response([
            'access_token' => 'shpat_plaintext_token',
            'scope' => 'read_products',
        ]),
    ]);

    Shop::create(['config' => ['sprite_key' => 'clothes_shop']]);

    Cache::put(ShopifyController::STATE_CACHE_PREFIX.'expected-state', 'example-store.myshopify.com');

    $this->get('/shopify/auth-redirect?'.http_build_query(signShopifyParams([
        'shop' => 'example-store.myshopify.com',
        'code' => 'auth-code',
        'state' => 'expected-state',
        'timestamp' => '1700000000',
    ])))->assertRedirect();

    expect(ShopifyInstall::where('shop_domain', 'example-store.myshopify.com')->sole()->shop_id)->toBeNull();
});

test('callback rejects a mismatched state and stores nothing', function () {
    Http::fake();

    Cache::put(ShopifyController::STATE_CACHE_PREFIX.'expected-state', 'example-store.myshopify.com');

    $this->get('/shopify/auth-redirect?'.http_build_query(signShopifyParams([
        'shop' => 'example-store.myshopify.com',
        'code' => 'auth-code',
        'state' => 'forged-state',
        'timestamp' => '1700000000',
    ])))->assertForbidden();

    Http::assertNothingSent();
    expect(ShopifyInstall::count())->toBe(0);
});

test('callback associates the install with the shop whose shop link matches the domain', function () {
    Http::fake([
        'b1rjj1-wi.myshopify.com/admin/oauth/access_token' => Http::response([
            'access_token' => 'shpat_plaintext_token',
            'scope' => 'read_products',
        ]),
    ]);

    $clothesShop = Shop::create(['config' => [
        'sprite_key' => 'clothes_shop',
        'shop_link' => 'https://b1rjj1-wi.myshopify.com/',
    ]]);

    Cache::put(ShopifyController::STATE_CACHE_PREFIX.'expected-state', 'b1rjj1-wi.myshopify.com');

    $this->get('/shopify/auth-redirect?'.http_build_query(signShopifyParams([
        'shop' => 'b1rjj1-wi.myshopify.com',
        'code' => 'auth-code',
        'state' => 'expected-state',
        'timestamp' => '1700000000',
    ])))->assertRedirect();

    expect(ShopifyInstall::where('shop_domain', 'b1rjj1-wi.myshopify.com')->sole()->shop_id)->toBe($clothesShop->id);
});
