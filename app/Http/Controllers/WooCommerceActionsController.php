<?php

namespace App\Http\Controllers;

use App\Models\WooCommerceInstall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WooCommerceActionsController extends Controller
{
    public const WEBHOOK_TOPICS = ['order.created', 'order.updated'];

    public function apiRequest(WooCommerceInstall $install, string $method, string $path, array $data = []): ?array
    {
        try {
            $response = Http::withBasicAuth($install->consumer_key, $install->consumer_secret)
                ->acceptJson()->send($method, $install->store_url.'/wp-json/wc/v3'.$path, $data === [] ? [] : ['json' => $data]);
        } catch (ConnectionException $exception) {
            Log::error('WooCommerce API request errored', [
                'store_url' => $install->store_url,
                'method' => $method,
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        if ($response->failed()) {
            Log::error('WooCommerce API request failed', [
                'store_url' => $install->store_url,
                'method' => $method,
                'path' => $path,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        return $response->json() ?? [];
    }

    public function setupWebhooks(WooCommerceInstall $install, bool $deleteFirst = false): void
    {
        if ($deleteFirst) {
            $this->deleteWebhooks($install);
        }

        foreach (self::WEBHOOK_TOPICS as $topic) {
            $this->apiRequest($install, 'POST', '/webhooks', [
                'name' => 'MeoPortfolious '.$topic,
                'topic' => $topic,
                'delivery_url' => route('woocommerce.order'),
                'secret' => $install->webhook_secret,
                'status' => 'active',
            ]);
        }
    }

    private function deleteWebhooks(WooCommerceInstall $install): void
    {
        $webhooks = $this->apiRequest($install, 'GET', '/webhooks?per_page=100') ?? [];

        foreach ($webhooks as $webhook) {
            if (($webhook['delivery_url'] ?? null) !== route('woocommerce.order')) {
                continue;
            }

            $this->apiRequest($install, 'DELETE', '/webhooks/'.$webhook['id'].'?force=true');
        }
    }
}
