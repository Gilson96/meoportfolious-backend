<?php

namespace App\Http\Controllers;

use App\Events\GameSessionInventoryUpdated;
use App\Http\Controllers\Concerns\VerifiesShopifyWebhooks;
use App\Jobs\ProcessShopifyWebhookJob;
use App\Models\GameSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopifyInstall;
use App\Models\ShopSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ShopifyController extends Controller
{
    use VerifiesShopifyWebhooks;

    public const STATE_CACHE_PREFIX = 'shopify_oauth_state:';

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
        Cache::put(self::STATE_CACHE_PREFIX.$state, $shopDomain, now()->addMinutes(10));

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
        $expectedShopDomain = Cache::pull(self::STATE_CACHE_PREFIX.$request->query('state', ''));

        if (! $this->isValidShopDomain($shopDomain)
            || ! $this->checkHMAC($request)
            || $expectedShopDomain !== $shopDomain) {
            abort(403);
        }

        $token = $this->accessToken($shopDomain, (string) $request->query('code'));

        if ($token === null || ! isset($token->access_token)) {
            abort(403);
        }

        /** @var ShopifyInstall $install */
        $install = ShopifyInstall::updateOrCreate(
            ['shop_domain' => $shopDomain],
            [
                'access_token' => $token->access_token,
                'refresh_token' => $token->refresh_token ?? null,
                'access_token_expires_at' => isset($token->expires_in) ? now()->addSeconds((int) $token->expires_in) : null,
                'refresh_token_expires_at' => isset($token->refresh_token_expires_in) ? now()->addSeconds((int) $token->refresh_token_expires_in) : null,
                'scopes' => $token->scope ?? '',
            ],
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
        $shopByLink = Shop::query()
            ->where('config->shop_link', 'https://'.$shopDomain.'/')
            ->orderBy('id')
            ->first();

        if ($shopByLink !== null) {
            return $shopByLink;
        }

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
            'expiring' => 1,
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
        $logContext = [
            'shop_domain' => $request->header('X-Shopify-Shop-Domain'),
            'webhook_id' => $request->header('X-Shopify-Webhook-Id'),
            'external_order_id' => (string) $request->input('id'),
        ];

        Log::info('Shopify order webhook: received', $logContext);

        if (! $this->hasValidWebhookSignature($request)) {
            Log::warning('Shopify order webhook: rejected, invalid HMAC signature', $logContext);

            abort(403);
        }

        $install = ShopifyInstall::query()->where('shop_domain', $request->header('X-Shopify-Shop-Domain'))->first();

        if ($install === null) {
            Log::warning('Shopify order webhook: rejected, no Shopify install for this shop domain', $logContext);

            abort(404);
        }

        Log::info('Shopify order webhook: where the shop session id was looked for', [
            ...$logContext,
            'note_attribute_names' => collect($request->input('note_attributes', []))->pluck('name')->all(),
            'line_item_property_names' => collect($request->input('line_items', []))
                ->flatMap(fn (array $lineItem): array => collect($lineItem['properties'] ?? [])->pluck('name')->all())
                ->unique()
                ->values()
                ->all(),
            'has_note' => filled($request->input('note')),
            'source_name' => $request->input('source_name'),
            'landing_site' => $request->input('landing_site'),
        ]);

        $payload = $this->orderPayloadFrom($request);

        if ($payload['shop_session_id'] === null) {
            Log::warning('Shopify order webhook: the order has no shop_session_id note attribute, so the handler will skip it', $logContext);
        }

        ProcessShopifyWebhookJob::dispatch($install, 'orders/create', $payload);

        Log::info('Shopify order webhook: queued for processing', [
            ...$logContext,
            'shop_session_id' => $payload['shop_session_id'],
            'line_items' => $payload['line_items'],
            'total_price' => $payload['total_price'],
            'queue_connection' => config('queue.default'),
        ]);

        return response()->noContent();
    }

    public function cartBuy(Request $request, ShopifyActionsController $shopifyActions): JsonResponse
    {
        $validated = $request->validate([
            'shop_session_id' => ['required', 'uuid'],
            'purchase_token' => ['required', 'string', 'size:64'],
            'cart_id' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'regex:/^\d+$/'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $shopSession = ShopSession::query()
            ->with('gameSession')
            ->whereNull('closed_at')
            ->findOrFail($validated['shop_session_id']);
        $gameSession = $shopSession->gameSession;

        abort_unless($shopSession->hasValidPurchaseToken($validated['purchase_token']), 403);
        abort_if($shopSession->hasExpired() || $gameSession->hasExpired(), 404);

        $productIds = collect($validated['items'])->pluck('product_id')->map(fn ($productId) => (string) $productId)->unique()->sort()->values();

        $externalOrderId = 'cart-'.md5($validated['cart_id'].'|'.$shopSession->id.'|'.$productIds->implode(','));
        $existingOrder = Order::query()->where('external_order_id', $externalOrderId)->first();

        if ($existingOrder !== null) {
            return response()->json([
                'credits' => $gameSession->credits,
                'purchased' => $existingOrder->payload['purchased'] ?? [],
            ]);
        }

        $items = Item::query()
            ->where('shop_id', $shopSession->shop_id)
            ->where('active', true)
            ->whereIn('external_product_id', $productIds)
            ->orderBy('id')
            ->get();

        if ($items->count() !== $productIds->count()) {
            abort(422, 'One or more items in the cart are not available.');
        }

        // Outfits and pets can be bought again to switch back to them; only the one currently
        // in use (worn outfit / following pet) is blocked.
        $isInUse = fn (Item $item): bool => $item->id === ($item->type === 'pet'
            ? $gameSession->equipped_pet_id
            : $gameSession->equipped_item_id);

        $itemsToBuy = $items->reject($isInUse);

        if ($itemsToBuy->isEmpty()) {
            abort(422, $items->contains(fn (Item $item): bool => $item->type === 'pet')
                ? 'This pet is already with you.'
                : 'You are already wearing this.');
        }

        $install = $shopSession->shop->resolveShopifyInstall() ?? abort(404);

        $data = $shopifyActions->graphQLRequestSetup($install->shop_domain, <<<'GRAPHQL'
            query GetProductPrices($ids: [ID!]!) {
                nodes(ids: $ids) {
                    ... on Product {
                        id
                        priceRangeV2 {
                            minVariantPrice {
                                amount
                            }
                        }
                    }
                }
            }
            GRAPHQL, [
            'ids' => $itemsToBuy->map(fn (Item $item): string => 'gid://shopify/Product/'.$item->external_product_id)->values()->all(),
        ]);

        $prices = collect(data_get($data, 'nodes', []))
            ->filter()
            ->mapWithKeys(fn (array $product): array => [Str::afterLast($product['id'], '/') => data_get($product, 'priceRangeV2.minVariantPrice.amount')]);

        if ($itemsToBuy->contains(fn (Item $item): bool => $prices->get($item->external_product_id) === null)) {
            abort(502, 'Could not get the prices from Shopify.');
        }

        $total = $itemsToBuy->sum(fn (Item $item): int => (int) round((float) $prices[$item->external_product_id] * 100));

        if ($gameSession->credits < $total) {
            abort(422, 'Not enough credits.');
        }

        $purchased = $itemsToBuy->pluck('sprite_key')->values()->all();

        $order = DB::transaction(function () use ($externalOrderId, $shopSession, $gameSession, $total, $validated, $purchased, $itemsToBuy): Order {
            $gameSession->setRawAttributes(GameSession::query()->lockForUpdate()->findOrFail($gameSession->id)->getAttributes(), true);

            $order = Order::query()->firstOrCreate(
                ['external_order_id' => $externalOrderId],
                [
                    'shop_id' => $shopSession->shop_id,
                    'game_session_id' => $gameSession->id,
                    'shop_session_id' => $shopSession->id,
                    'total' => $total,
                    'payload' => [
                        'cart_id' => $validated['cart_id'],
                        'items' => $validated['items'],
                        'purchased' => $purchased,
                    ],
                ],
            );

            if ($order->wasRecentlyCreated) {
                if ($gameSession->credits < $total) {
                    abort(422, 'Not enough credits.');
                }

                $gameSession->inventory()->syncWithoutDetaching($itemsToBuy->pluck('id'));
                $gameSession->deductCredits($total);

                $outfit = $itemsToBuy->reject(fn (Item $item): bool => $item->type === 'pet')->last();
                $pet = $itemsToBuy->filter(fn (Item $item): bool => $item->type === 'pet')->last();

                $gameSession->update(array_filter([
                    'equipped_item_id' => $outfit?->id,
                    'equipped_pet_id' => $pet?->id,
                ]));
            }

            return $order;
        });

        if ($order->wasRecentlyCreated) {
            GameSessionInventoryUpdated::dispatch($gameSession, $purchased);
        }

        return response()->json([
            'credits' => $gameSession->fresh()->credits,
            'purchased' => $order->payload['purchased'],
        ]);
    }

    private function orderPayloadFrom(Request $request): array
    {
        return [
            'external_order_id' => (string) $request->input('id'),
            'order_number' => $request->input('order_number'),
            'created_at' => $request->input('created_at'),
            'total_price' => $request->input('total_price'),
            'shop_session_id' => collect($request->input('note_attributes', []))->firstWhere('name', 'shop_session_id')['value'] ?? null,
            'line_items' => $request->input('line_items.0.title'),
        ];
    }
}
