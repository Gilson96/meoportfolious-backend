<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifiesShopifyWebhooks;
use App\Jobs\ProcessShopifyWebhookJob;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ShopifyController extends Controller
{
    use VerifiesShopifyWebhooks;

    public const STATE_SESSION_KEY = 'shopify_oauth_state';

    public function getAuth(Request $request): RedirectResponse|View
    {
        $shopDomain = $request->query('shop');

        if (! $this->isValidShopDomain($shopDomain) || ! $this->checkHMAC($request)) {
            abort(403);
        }

        $install = ShopifyInstall::query()->with('shop')->where('shop_domain', $shopDomain)->first();

        if ($install !== null) {
            return view('welcome', [
                'shopDomain' => $shopDomain,
            ]);
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE_SESSION_KEY, $state);

        return redirect('https://'.$shopDomain.'/admin/oauth/authorize?'.http_build_query([
            'client_id' => config('services.shopify.client_id'),
            'scope' => config('services.shopify.scopes'),
            'redirect_uri' => route('shopify.auth-redirect'),
            'state' => $state,
        ]));
    }

    public function authRedirect(Request $request, ShopifyActionsController $shopifyActions): RedirectResponse
    {
        $shopDomain = $request->query('shop');
        $expectedState = $request->session()->pull(self::STATE_SESSION_KEY);

        if (! $this->isValidShopDomain($shopDomain)
            || ! $this->checkHMAC($request)
            || ! is_string($expectedState)
            || ! hash_equals($expectedState, (string) $request->query('state', ''))) {
            abort(403);
        }

        $token = $this->accessToken($shopDomain, (string) $request->query('code'));

        if ($token === null || ! isset($token->access_token)) {
            abort(403);
        }

        /** @var ShopifyInstall $install */
        $install = ShopifyInstall::updateOrCreate(
            ['shop_domain' => $shopDomain],
            ['access_token' => $token->access_token, 'scopes' => $token->scope ?? ''],
        );

        $shop = $this->findShopForDomain($shopDomain);

        if ($shop !== null) {
            $install->shop()->associate($shop)->save();
            $shop->config = [...$shop->config, 'shop_link' => 'https://'.$shopDomain.'/'];
            $shop->save();

            $shopifyActions->setupWebhooks($shopDomain, deleteFirst: true);
        }

        return redirect($this->shopAppUrl($shopDomain));
    }

    protected function findShopForDomain(string $shopDomain): ?Shop
    {
        $shopName = Str::before(Str::before($shopDomain, '.'), '-');

        return Shop::query()
            ->where('config->sprite_key', 'like', '%'.$shopName.'%')
            ->orderBy('id')
            ->first();
    }

    protected function shopAppUrl(string $shopDomain): string
    {
        return 'https://'.$shopDomain.'/admin/apps/'.config('services.shopify.client_id');
    }

    protected function accessToken(string $shopDomain, string $code): ?\stdClass
    {
        $response = Http::asForm()->post("https://{$shopDomain}/admin/oauth/access_token", [
            'client_id' => config('services.shopify.client_id'),
            'client_secret' => config('services.shopify.secret'),
            'code' => $code,
        ]);

        return $response->successful() ? $response->object() : null;
    }

    protected function isValidShopDomain(mixed $shop): bool
    {
        return is_string($shop) && preg_match('/^[a-z0-9][a-z0-9\-]*\.myshopify\.com$/i', $shop) === 1;
    }

    protected function checkHMAC(Request $request): bool
    {
        if (config('services.shopify.secret') === null) {
            return false;
        }

        $query = $request->query();
        $hmac = (string) $request->query('hmac', '');

        unset($query['hmac'], $query['signature']);
        ksort($query);

        $message = collect($query)
            ->map(fn ($value, $key) => $key.'='.str_replace(['%', '&'], ['%25', '%26'], (string) $value))
            ->implode('&');

        $expectedHmac = hash_hmac('sha256', $message, (string) config('services.shopify.secret'));

        return hash_equals($expectedHmac, $hmac);
    }

    public function appUninstall(Request $request): Response
    {
        if (! $this->hasValidWebhookSignature($request)) {
            abort(403);
        }

        ShopifyInstall::query()
            ->where('shop_domain', $request->header('X-Shopify-Shop-Domain'))
            ->delete();

        return response()->noContent();
    }

    public function shopifyOrder(Request $request): Response
    {
        if (! $this->hasValidWebhookSignature($request)) {
            abort(403);
        }

        $install = ShopifyInstall::query()->where('shop_domain', $request->header('X-Shopify-Shop-Domain'))->first();

        if ($install === null) {
            abort(404);
        }

        ProcessShopifyWebhookJob::dispatch($install, 'orders/create', $this->orderPayloadFrom($request));

        return response()->noContent();
    }

    private function orderPayloadFrom(Request $request): array
    {
        return [
            'external_order_id' => (string) $request->input('id'),
            'order_number' => $request->input('order_number'),
            'created_at' => $request->input('created_at'),
            'total_price' => $request->input('total_price'),
            'shop_session_id' => collect($request->input('note_attributes', []))->firstWhere('name', 'shop_session_id')['value'] ?? null,
            'line_items' => $request['line_items'][0]['title'],
        ];
    }
}
