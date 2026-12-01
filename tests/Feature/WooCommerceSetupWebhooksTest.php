<?php

use App\Http\Controllers\WooCommerceActionsController;
use App\Models\WooCommerceInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

test('setup webhooks deletes only our old hooks and creates both topics with the install secret', function () {
    Http::fake(function (Request $request) {
        if ($request->method() === 'GET') {
            return Http::response([
                ['id' => 1, 'delivery_url' => route('woocommerce.order')],
                ['id' => 2, 'delivery_url' => 'https://other.test/hook'],
            ]);
        }

        return Http::response(['id' => 9]);
    });

    (new WooCommerceActionsController)->setupWebhooks($this->install, deleteFirst: true);

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && str_contains($request->url(), '/webhooks/1'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/webhooks/2'));

    foreach (['order.created', 'order.updated'] as $topic) {
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->data()['topic'] === $topic
            && $request->data()['secret'] === 'whsec_test'
            && $request->data()['delivery_url'] === route('woocommerce.order'));
    }
});

test('setup webhooks command fails for an unknown store', function () {
    $this->artisan('woocommerce:setup-webhooks', ['store_url' => 'https://unknown.test'])
        ->assertFailed();
});
