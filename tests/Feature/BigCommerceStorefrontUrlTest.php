<?php

use App\Http\Controllers\BigCommerceActionsController;
use App\Models\BigCommerceInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->install = BigCommerceInstall::create([
        'store_hash' => 'abc123',
        'access_token' => 'token',
        'scopes' => '',
    ]);
});

test('the storefront url is the channel site url with a trailing slash', function () {
    Http::fake(['*/v3/channels/1/site' => Http::response(['data' => ['url' => 'https://pets-s8.mybigcommerce.com']])]);

    expect(app(BigCommerceActionsController::class)->getStorefrontUrl($this->install))
        ->toBe('https://pets-s8.mybigcommerce.com/');
});

test('the storefront url is null when BigCommerce does not return it', function () {
    Http::fake(['*/v3/channels/1/site' => Http::response([], 404)]);

    expect(app(BigCommerceActionsController::class)->getStorefrontUrl($this->install))->toBeNull();
});
