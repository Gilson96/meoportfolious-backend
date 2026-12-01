<?php

use App\Models\Shop;
use App\Models\WooCommerceInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('connect saves a nonce and redirects to the store authorize page', function () {
    $response = $this->get('/woocommerce/connect?store_url=https://Gilson-Store.test/');

    $install = WooCommerceInstall::where('store_url', 'https://gilson-store.test')->firstOrFail();

    $response->assertRedirectContains('https://gilson-store.test/wc-auth/v1/authorize?');

    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($install->connect_nonce)->not->toBeNull()
        ->and($query['user_id'])->toBe($install->connect_nonce)
        ->and($query['scope'])->toBe('read_write');
});

test('connect replaces the nonce when the store connects again', function () {
    WooCommerceInstall::create([
        'store_url' => 'https://gilson-store.test',
        'connect_nonce' => 'old-nonce',
    ]);

    $this->get('/woocommerce/connect?store_url=https://gilson-store.test')
        ->assertRedirect();

    expect(WooCommerceInstall::count())->toBe(1)
        ->and(WooCommerceInstall::first()->connect_nonce)->not->toBe('old-nonce');
});

test('connect rejects a missing store url', function () {
    $this->getJson('/woocommerce/connect')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('store_url');
});

test('return redirects the merchant back to the store plugin page after connecting', function () {
    $this->get('/woocommerce/connect?store_url=https://gilson-store.test');

    $this->get(route('woocommerce.return'))
        ->assertRedirect('https://gilson-store.test/wp-admin/admin.php?page=meoportfolious&connected=1');
});

test('return without a connect in progress is forbidden', function () {
    $this->get(route('woocommerce.return'))
        ->assertForbidden();
});

test('auth callback with the connect nonce saves the keys, clears the nonce and links the shop', function () {
    $shop = Shop::create(['config' => ['provider' => 'woocommerce']]);

    $install = WooCommerceInstall::create([
        'store_url' => 'https://gilson-store.test',
        'connect_nonce' => 'connect-nonce',
    ]);

    $this->postJson(route('woocommerce.auth-callback'), [
        'user_id' => 'connect-nonce',
        'consumer_key' => 'ck_test',
        'consumer_secret' => 'cs_test',
    ])->assertOk();

    $install->refresh();

    expect($install->consumer_key)->toBe('ck_test')
        ->and($install->consumer_secret)->toBe('cs_test')
        ->and($install->webhook_secret)->not->toBeNull()
        ->and($install->connect_nonce)->toBeNull()
        ->and($install->shop_id)->toBe($shop->id)
        ->and($shop->fresh()->config['shop_link'])->toBe('https://gilson-store.test');
});

test('auth callback with an unknown nonce is forbidden', function () {
    WooCommerceInstall::create([
        'store_url' => 'https://gilson-store.test',
        'connect_nonce' => 'connect-nonce',
    ]);

    $this->postJson(route('woocommerce.auth-callback'), [
        'user_id' => 'wrong-nonce',
        'consumer_key' => 'ck_test',
        'consumer_secret' => 'cs_test',
    ])->assertForbidden();
});

test('auth callback without a nonce is forbidden', function () {
    WooCommerceInstall::create([
        'store_url' => 'https://gilson-store.test',
        'connect_nonce' => null,
    ]);

    $this->postJson(route('woocommerce.auth-callback'), [
        'consumer_key' => 'ck_test',
        'consumer_secret' => 'cs_test',
    ])->assertForbidden();
});
