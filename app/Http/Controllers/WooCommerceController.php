<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWooCommerceWebhookJob;
use App\Models\Shop;
use App\Models\WooCommerceInstall;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WooCommerceController extends Controller
{
    public const STORE_URL_SESSION_KEY = 'woocommerce_store_url';

    public function connect(Request $request)
    {
        $request->validate(['store_url' => ['required', 'url']]);

        $storeUrl = WooCommerceInstall::normaliseUrl($request->input('store_url'));
        $connectNonce = Str::random(40);

        Log::info('WooCommerce connect: started', ['store_url' => $storeUrl]);

        $request->session()->put(self::STORE_URL_SESSION_KEY, $storeUrl);

        WooCommerceInstall::updateOrCreate(
            ['store_url' => $storeUrl],
            ['connect_nonce' => $connectNonce],
        );

        Log::info('WooCommerce connect: redirecting to store authorize page', ['store_url' => $storeUrl]);

        return redirect($storeUrl.'/wc-auth/v1/authorize?'.http_build_query([
            'app_name' => config('services.woocommerce.app_name'),
            'scope' => 'read_write',
            'user_id' => $connectNonce,
            'return_url' => route('woocommerce.return'),
            'callback_url' => route('woocommerce.auth-callback'),
        ]));
    }

    public function authCallback(Request $request, WooCommerceActionsController $wooCommerceActions)
    {
        $install = WooCommerceInstall::query()
            ->whereNotNull('connect_nonce')
            ->where('connect_nonce', $request->input('user_id'))
            ->first();

        if ($install === null) {
            Log::warning('WooCommerce auth callback: rejected, no install waiting for this connect nonce', [
                'has_user_id' => $request->filled('user_id'),
            ]);

            abort(403);
        }

        Log::info('WooCommerce auth callback: install matched, saving keys', ['store_url' => $install->store_url]);

        $install->update([
            'consumer_key' => $request->input('consumer_key'),
            'consumer_secret' => $request->input('consumer_secret'),
            'webhook_secret' => Str::random(64),
            'connect_nonce' => null,
        ]);

        $shop = Shop::query()->where('config->provider', 'woocommerce')->orderBy('id')->first();

        if ($shop !== null) {
            $install->shop()->associate($shop)->save();
            $shop->config = [...$shop->config, 'shop_link' => $install->store_url];
            $shop->save();

            $wooCommerceActions->setupWebhooks($install, deleteFirst: true);
        }

        return response()->json();
    }

    public function authReturn(Request $request)
    {
        $storeUrl = $request->session()->pull(self::STORE_URL_SESSION_KEY);

        if ($storeUrl === null) {
            Log::warning('WooCommerce return: rejected, no store URL in session');

            abort(403);
        }

        return redirect($storeUrl.'/wp-admin/admin.php?'.http_build_query([
            'page' => 'meoportfolious',
            'connected' => 1,
        ]));
    }

    public function orderWebhook(Request $request)
    {
        $logContext = [
            'source' => $request->header('X-WC-Webhook-Source'),
            'webhook_topic' => $request->header('X-WC-Webhook-Topic'),
            'webhook_id' => $request->header('X-WC-Webhook-Delivery-ID'),
        ];

        Log::info('WooCommerce order webhook: received', $logContext);

        if (! $this->hasValidWebhookSignature($request)) {
            Log::warning('WooCommerce order webhook: rejected, invalid signature', $logContext);

            abort(403);
        }

        $install = WooCommerceInstall::query()->where('store_url', WooCommerceInstall::normaliseUrl($logContext['source']))->first();

        if ($install === null) {
            Log::warning('WooCommerce order webhook: rejected, no WooCommerce install for this shop domain', $logContext);

            abort(404);
        }

        ProcessWooCommerceWebhookJob::dispatch($install, $logContext['webhook_topic'], $request->json()->all());

        Log::info('WooCommerce order webhook: queued for processing', $logContext);

        return response()->noContent();
    }

    protected function hasValidWebhookSignature(Request $request): bool
    {
        $signature = $request->header('X-WC-Webhook-Signature');

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $source = $request->header('X-WC-Webhook-Source');

        if (! is_string($source) || $source === '') {
            return false;
        }

        $install = WooCommerceInstall::query()
            ->where('store_url', WooCommerceInstall::normaliseUrl($source))
            ->first();

        if ($install === null || ! is_string($install->webhook_secret) || $install->webhook_secret === '') {
            return false;
        }

        $expectedSignature = base64_encode(hash_hmac('sha256', $request->getContent(), $install->webhook_secret, true));

        return hash_equals($expectedSignature, $signature);
    }
}
