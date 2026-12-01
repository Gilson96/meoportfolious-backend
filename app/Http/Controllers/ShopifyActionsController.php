<?php

namespace App\Http\Controllers;

use App\Models\ShopifyInstall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ShopifyActionsController extends Controller
{
    public const WEBHOOK_TOPICS = ['APP_UNINSTALLED', 'ORDERS_CREATE'];

    public function graphQLRequestSetup(string $shopDomain, string $query, array $variables = []): ?array
    {
        $install = ShopifyInstall::query()->with('shop')->where('shop_domain', $shopDomain)->first();

        if ($install === null) {
            Log::error('Shopify GraphQL request attempted for a shop without an install', ['shop' => $shopDomain]);

            return null;
        }

        $url = 'https://'.$install->shop_domain.'/admin/api/2026-10'.'/graphql.json';

        try {
            $response = Http::withHeaders(['X-Shopify-Access-Token' => $install->access_token])
                ->acceptJson()
                ->post($url, array_filter(['query' => $query, 'variables' => $variables]));
        } catch (ConnectionException $exception) {
            Log::error('Shopify GraphQL request errored', [
                'shop_domain' => $install->shop_domain,
                'url' => $url,
                'error' => $exception->getMessage(),
                'variables' => $variables,
            ]);

            return null;
        }

        $this->logShopifyErrors($response, $install->shop_domain, $query, $variables);

        return $response->json('data');
    }

    private function logShopifyErrors(Response $response, string $shopDomain, string $query, array $variables): void
    {
        $context = [
            'shop_domain' => $shopDomain,
            'status' => $response->status(),
            'query' => $query,
            'variables' => $variables,
        ];

        $topLevelErrors = $response->json('errors');

        if ($response->failed() || filled($topLevelErrors)) {
            Log::error('Shopify GraphQL request returned errors', [
                ...$context,
                'errors' => $topLevelErrors ?? $response->body(),
            ]);
        }

        foreach ((array) $response->json('data') as $operationName => $operationResult) {
            $userErrors = data_get($operationResult, 'userErrors');

            if (filled($userErrors)) {
                Log::error('Shopify GraphQL mutation returned userErrors', [
                    ...$context,
                    'operation' => $operationName,
                    'user_errors' => $userErrors,
                ]);
            }
        }
    }

    public function setupWebhooks(string $shopDomain, bool $deleteFirst = false): void
    {
        if ($deleteFirst) {
            $this->deleteWebhooksByTopic($shopDomain, self::WEBHOOK_TOPICS);
        }

        $this->addWebhookByGraphQL($shopDomain, 'ORDERS_CREATE', route('shopify.order_create'));
        $this->addWebhookByGraphQL($shopDomain, 'APP_UNINSTALLED', route('shopify.app_uninstalled'));
    }

    public function addWebhookByGraphQL(string $shopDomain, string $topic, string $uri): ?array
    {
        return $this->graphQLRequestSetup($shopDomain, <<<GRAPHQL
            mutation {
                webhookSubscriptionCreate(
                    topic: $topic
                    webhookSubscription: {
                        format: JSON,
                        uri: "$uri"
                    }
                ) {
                    userErrors {
                        field
                        message
                    }
                    webhookSubscription {
                        id
                    }
                }
            }
        GRAPHQL);
    }

    public function deleteWebhooksByTopic(string $shopDomain, array $topics): void
    {
        $listWebhooksQuery = <<<'GRAPHQL'
            query {
                webhookSubscriptions(first: 20) {
                    edges {
                        node {
                            id
                            topic
                        }
                    }
                }
            }
            GRAPHQL;

        $deleteWebhookMutation = <<<'GRAPHQL'
            mutation webhookSubscriptionDelete($id: ID!) {
                webhookSubscriptionDelete(id: $id) {
                    deletedWebhookSubscriptionId
                    userErrors {
                        field
                        message
                    }
                }
            }
            GRAPHQL;

        $response = $this->graphQLRequestSetup($shopDomain, $listWebhooksQuery);
        $webhooks = data_get($response, 'webhookSubscriptions.edges', []);

        foreach ($webhooks as $webhook) {
            $webhookId = $webhook['node']['id'];
            $webhookTopic = $webhook['node']['topic'];

            if (! in_array($webhookTopic, $topics, true)) {
                continue;
            }

            $this->graphQLRequestSetup($shopDomain, $deleteWebhookMutation, ['id' => $webhookId]);
        }
    }

    public function getProducts(string $shopDomain): ?array
    {
        $data = $this->graphQLRequestSetup($shopDomain, <<<'GRAPHQL'
            query GetProducts {
                products(first: 100) {
                    nodes {
                        id
                        title
                        variants(first: 1) {
                            nodes {
                                id
                            }
                        }
                        featuredMedia {
                            ... on MediaImage {
                                image {
                                    url
                                    width
                                    height
                                }
                            }
                        }
                    }
                }
            }
            GRAPHQL);

        if ($data === null) {
            return null;
        }

        return data_get($data, 'products.nodes', []);
    }
}
