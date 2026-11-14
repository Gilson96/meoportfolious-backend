<?php

use App\Http\Controllers\ShopifyActionsController;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

test('graphQLRequestSetup posts the query to the shop admin api and returns the data', function () {
    $shop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    ShopifyInstall::factory()->for($shop)->create([
        'shop_domain' => 'shoes.myshopify.com',
        'access_token' => 'shpat_secret',
    ]);

    Http::fake([
        'shoes.myshopify.com/*' => Http::response(['data' => ['shop' => ['name' => 'Shoes']]]),
    ]);

    $data = (new ShopifyActionsController)->graphQLRequestSetup('shoes.myshopify.com', 'query { shop { name } }');

    expect($data)->toBe(['shop' => ['name' => 'Shoes']]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://shoes.myshopify.com/admin/api/2026-10/graphql.json'
        && $request->method() === 'POST'
        && $request->hasHeader('X-Shopify-Access-Token', 'shpat_secret')
        && $request['query'] === 'query { shop { name } }');
});

test('graphQLRequestSetup returns null when shopify responds with graphql errors', function () {
    $shop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    ShopifyInstall::factory()->for($shop)->create(['shop_domain' => 'shoes.myshopify.com']);

    Http::fake([
        '*' => Http::response(['errors' => [['message' => 'Field does not exist']]]),
    ]);

    expect((new ShopifyActionsController)->graphQLRequestSetup('shoes.myshopify.com', 'query { nope }'))->toBeNull();
});

test('graphQLRequestSetup returns null without calling shopify when the shop has no install', function () {
    Http::fake();

    expect((new ShopifyActionsController)->graphQLRequestSetup('unknown.myshopify.com', 'query { shop { name } }'))->toBeNull();

    Http::assertNothingSent();
});

test('deleteWebhooksByTopic sends the subscription id as a variable to the delete mutation', function () {
    $shop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    ShopifyInstall::factory()->for($shop)->create(['shop_domain' => 'shoes.myshopify.com']);

    Http::fake([
        '*' => Http::sequence()
            ->push(['data' => ['webhookSubscriptions' => ['edges' => [
                ['node' => ['id' => 'gid://shopify/WebhookSubscription/1', 'topic' => 'ORDERS_CREATE']],
                ['node' => ['id' => 'gid://shopify/WebhookSubscription/2', 'topic' => 'PRODUCTS_UPDATE']],
            ]]]])
            ->push(['data' => ['webhookSubscriptionDelete' => ['deletedWebhookSubscriptionId' => 'gid://shopify/WebhookSubscription/1', 'userErrors' => []]]]),
    ]);

    (new ShopifyActionsController)->deleteWebhooksByTopic('shoes.myshopify.com', ['ORDERS_CREATE']);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => str_contains($request['query'], 'webhookSubscriptionDelete')
        && $request['variables'] === ['id' => 'gid://shopify/WebhookSubscription/1']);
});

test('graphQLRequestSetup logs top-level graphql errors', function () {
    $shop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    ShopifyInstall::factory()->for($shop)->create(['shop_domain' => 'shoes.myshopify.com']);

    Http::fake([
        '*' => Http::response(['errors' => [['message' => 'Field does not exist']]]),
    ]);

    Log::shouldReceive('error')
        ->once()
        ->withArgs(fn (string $message, array $context) => $message === 'Shopify GraphQL request returned errors'
            && $context['errors'] === [['message' => 'Field does not exist']]);

    (new ShopifyActionsController)->graphQLRequestSetup('shoes.myshopify.com', 'query { nope }');
});

test('addWebhookByGraphQL logs userErrors when shopify rejects the subscription', function () {
    $shop = Shop::create(['config' => ['sprite_key' => 'shoes_shop']]);
    ShopifyInstall::factory()->for($shop)->create(['shop_domain' => 'shoes.myshopify.com']);

    $userErrors = [['field' => ['webhookSubscription', 'callbackUrl'], 'message' => 'Address for this topic has already been taken']];

    Http::fake([
        '*' => Http::response(['data' => ['webhookSubscriptionCreate' => [
            'userErrors' => $userErrors,
            'webhookSubscription' => null,
        ]]]),
    ]);

    Log::shouldReceive('error')
        ->once()
        ->withArgs(fn (string $message, array $context) => $message === 'Shopify GraphQL mutation returned userErrors'
            && $context['operation'] === 'webhookSubscriptionCreate'
            && $context['user_errors'] === $userErrors);

    (new ShopifyActionsController)->addWebhookByGraphQL('shoes.myshopify.com', 'ORDERS_CREATE', 'https://example.com/webhooks/orders');
});
