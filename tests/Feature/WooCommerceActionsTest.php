<?php

use App\Http\Controllers\WooCommerceActionsController;
use App\Models\WooCommerceInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->install = WooCommerceInstall::create([
        'store_url' => 'https://gilson-store.test',
        'consumer_key' => 'ck_test',
        'consumer_secret' => 'cs_test',
        'webhook_secret' => 'whsec_test',
    ]);
});

test('api request sends the json body with basic auth to the store rest api', function () {
    Http::fake(['gilson-store.test/*' => Http::response(['id' => 1])]);

    $response = (new WooCommerceActionsController)->apiRequest($this->install, 'POST', '/webhooks', ['name' => 'Orders']);

    expect($response)->toBe(['id' => 1]);

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://gilson-store.test/wp-json/wc/v3/webhooks'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('ck_test:cs_test'))
            && $request->data() === ['name' => 'Orders'];
    });
});

test('api request returns null when the store answers with an error', function () {
    Http::fake(['gilson-store.test/*' => Http::response(['code' => 'woocommerce_rest_cannot_view'], 401)]);

    expect((new WooCommerceActionsController)->apiRequest($this->install, 'GET', '/webhooks'))->toBeNull();
});

test('api request returns null when the store cannot be reached', function () {
    Http::fake(function () {
        throw new ConnectionException('Connection refused');
    });

    expect((new WooCommerceActionsController)->apiRequest($this->install, 'GET', '/webhooks'))->toBeNull();
});
