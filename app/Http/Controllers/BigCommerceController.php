<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBigCommerceWebhookJob;
use App\Models\BigCommerceInstall;
use App\Models\Shop;
use App\Models\ShopSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BigCommerceController extends Controller
{
    public function getAuth(Request $request, BigCommerceActionsController $bigCommerceActions): View
    {
        $token = $this->accessToken($request);

        if ($token === null || ! isset($token->access_token, $token->context)) {
            abort(403);
        }

        /** @var BigCommerceInstall $install */
        $install = BigCommerceInstall::updateOrCreate(
            ['store_hash' => Str::after($token->context, 'stores/')],
            ['access_token' => $token->access_token, 'scopes' => $token->scope ?? ''],
        );

        $shop = Shop::query()->where('config->provider', 'bigcommerce')->orderBy('id')->first();

        if ($shop !== null) {
            $install->shop()->associate($shop)->save();
            $shop->config = [...$shop->config, 'shop_link' => $bigCommerceActions->getStorefrontUrl($install) ?? $install->storeUrl()];
            $shop->save();

            $bigCommerceActions->setupWebhooks($install, deleteFirst: true);
        }

        return view('welcome', [
            'shopDomain' => $install->storeUrl(),
        ]);
    }

    public function authRedirect(Request $request): View
    {
        $claims = $this->verifiedSignedPayload($request->query('signed_payload_jwt'));

        if ($claims === null) {
            abort(403);
        }

        $install = BigCommerceInstall::query()
            ->where('store_hash', Str::after((string) $claims['sub'], 'stores/'))
            ->firstOrFail();

        return view('welcome', [
            'shopDomain' => $install->storeUrl(),
        ]);
    }

    public function uninstall(Request $request)
    {
        $claims = $this->verifiedSignedPayload($request->query('signed_payload_jwt'));

        if ($claims === null) {
            abort(403);
        }

        BigCommerceInstall::query()
            ->where('store_hash', Str::after((string) $claims['sub'], 'stores/'))
            ->delete();

        return response()->noContent();
    }

    public function orderWebhook(Request $request): Response
    {
        if (! $this->hasValidWebhookSecret($request)) {
            abort(401);
        }

        $logContext = [
            'producer' => $request->input('producer'),
            'scope' => $request->input('scope'),
            'order_id' => $request->input('order_id'),
        ];

        Log::info('BigCommerce order webhook: received', $logContext);

        if (! $this->hasValidWebhookSecret($request)) {
            Log::warning('BigCommerce order webhook: rejected, invalid webhokk secret', $logContext);

            abort(403);
        }

        $install = BigCommerceInstall::query()
            ->where('store_hash', Str::after((string) $request->input('producer'), 'stores/'))
            ->first();

        if ($install === null) {
            Log::warning('BigCommerce order webhook: rejecteed, no BigCommerce install for this store', $logContext);
            abort(404);
        }

        ProcessBigCommerceWebhookJob::dispatch($install, (string) $request->input('scope'), (int) $request->input('data.id'));

        Log::info('BigCommerce order webhook: queued for processing', $logContext);

        return response()->noContent();
    }

    public function linkCart(Request $request): Response
    {
        $validated = $request->validate([
            'shop_session_id' => ['required', 'uuid'],
            'cart_id' => ['required', 'string', 'max:255'],
        ]);

        $shopSession = ShopSession::query()
            ->whereNull('closed_at')
            ->findOrfail($validated['shop_session_id']);

        $shopSession->update(['external_cart_id' => $validated['cart_id']]);

        return response()->noContent();
    }

    protected function accessToken(Request $request): ?\stdClass
    {
        $response = Http::post('https://login.bigcommerce.com/oauth2/token', [
            'client_id' => config('services.bigcommerce.client_id'),
            'client_secret' => config('services.bigcommerce.secret'),
            'code' => $request->query('code'),
            'context' => $request->query('context'),
            'scope' => $request->query('scope'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('services.bigcommerce.redirect_uri'),
        ]);

        if (! $response->successful()) {
            Log::warning('BigCommerce install: token exchange failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        return $response->object();
    }

    protected function hasValidWebhookSecret(Request $request)
    {
        $secret = (string) config('services.bigcommerce.webhook_secret');

        if ($secret === '') {
            return false;
        }

        return hash_equals($secret, (string) $request->header('X-Webhook-Secret', ''));
    }

    protected function verifiedSignedPayload(mixed $jwt): ?array
    {
        $secret = (string) config('services.bigcommerce.secret');
        $parts = explode('.', (string) $jwt);

        if ($secret === '' || count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $signature] = $parts;

        $calculatedSignature = $this->base64UrlEncode(hash_hmac('sha256', $header.'.'.$payload, $secret, true));

        if (! hash_equals($calculatedSignature, $signature)) {
            return null;
        }

        $claims = json_decode($this->base64UrlDecode($payload), true);

        if (! is_array($claims)
            || ($claims['aud'] ?? null) !== config('services.bigcommerce.client_id')
            || ($claims['iss' ?? null]) !== 'bc'
            || ($claims['exp'] ?? 0) < time()) {
            return null;
        }

        return $claims;
    }

    // Base64 URL-safe encoding.
    // swaps + for - and / for _, making it safer to use in URLs.
    // rtrim(..., '=')
    protected function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    protected function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }
}
