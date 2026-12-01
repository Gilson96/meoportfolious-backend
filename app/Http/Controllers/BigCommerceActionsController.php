<?php

namespace App\Http\Controllers;

use App\Models\BigCommerceInstall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BigCommerceActionsController extends Controller
{
    public const WEBHOOK_SCOPES = ['store/order/created', 'store/order/statusUpdated'];

    public function apiRequest(BigCommerceInstall $install, string $method, string $path, array $data = []): ?array
    {
        $url = 'https://api.bigcommerce.com/stores/'.$install->store_hash.$path;

        try {
            $response = Http::withHeaders(['X-Auth-Token' => $install->access_token])
                ->acceptJson()
                ->send($method, $url, $data === [] ? [] : ['json' => $data]);
        } catch (ConnectionException $exception) {
            Log::error('BigCommerce API request errored', [
                'store_hash' => $install->store_hash,
                'method' => $method,
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        if ($response->failed()) {
            Log::error('BigCommerce API request failed', [
                'store_hash' => $install->store_hash,
                'method' => $method,
                'path' => $path,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        return $response->json() ?? [];
    }

    public function setupWebhooks(BigCommerceInstall $install, bool $deleteFirst = false): void
    {
        if ($deleteFirst) {
            $this->deleteWebhooksByScope($install, self::WEBHOOK_SCOPES);
        }

        foreach (self::WEBHOOK_SCOPES as $scope) {
            $this->addWebhookByScope($install, $scope, route('bigcommerce.order'));
        }
    }

    public function addWebhookByScope(BigCommerceInstall $install, string $scope, string $destination): ?array
    {
        return $this->apiRequest($install, 'POST', '/v3/hooks', [
            'scope' => $scope,
            'destination' => $destination,
            'is_active' => true,
            'headers' => ['X-Webhook-Secret' => config('services.bigcommerce.webhook_secret')],
        ]);
    }

    public function deleteWebhooksByScope(BigCommerceInstall $install, array $scopes): void
    {
        $response = $this->apiRequest($install, 'GET', '/v3/hooks');
        $webhooks = data_get($response, 'data', []);

        foreach ($webhooks as $webhook) {
            if (! in_array($webhook['scope'], $scopes, true)) {
                continue;
            }

            $this->apiRequest($install, 'DELETE', '/v3/hooks/'.$webhook['id']);
        }
    }

    public function getStorefrontUrl(BigCommerceInstall $install): ?string
    {
        $url = data_get($this->apiRequest($install, 'GET', '/v3/channels/1/site'), 'data.url');

        return $url === null ? null : rtrim($url, '/').'/';
    }

    public function getOrder(BigCommerceInstall $install, int $orderId): ?array
    {
        return $this->apiRequest($install, 'GET', '/v2/orders/'.$orderId);
    }

    public function getOrderProducts(BigCommerceInstall $install, int $orderId): ?array
    {
        return $this->apiRequest($install, 'GET', '/v2/orders/'.$orderId.'/products');
    }
}
