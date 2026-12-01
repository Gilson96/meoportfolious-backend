# Arcade shop on WooCommerce, with game widgets: plan

The two new features become one shop, the **Arcade**:

- The Arcade is a **WooCommerce** store. It works like the Shopify and BigCommerce shops: the player checks out, WooCommerce tells Laravel, and the item goes into the player's inventory with credits taken off.
- What it sells is **cartridges**. Each cartridge unlocks one mini game.
- Each mini game is a **modern widget**: one static JS file served by the new `meoportfolious-widgets` app on AWS Lambda. This is the same setup as `reviews-reactwidgets` + `reviews-widgetengine`.
- A **MeoPortfolious WordPress plugin** does two jobs, the same two jobs the REVIEWS WooCommerce plugin does:
  1. it ties each order to the player;
  2. it puts the game widgets on the store's pages.
- **Each play costs 1 credit.** Players can't earn credits anywhere, and that's on purpose.

Nothing here is built or run yet. Code blocks show the shape of each file, not finished or tested code.

---

## Part 1: The design

### Why one shop works: REVIEWS widgets don't belong to a platform

A REVIEWS widget is one JS file plus a `<div data-widget-id=…>`. Each integration only puts those on the page:

| Platform | How the REVIEWS widget gets on the page |
|---|---|
| Shopify | The app's theme blocks (floating widget, rating snippet) |
| WooCommerce | The plugin (`wp_enqueue_script`, shortcodes, `wp_footer`, product template hooks) |
| BigCommerce | Script Manager |

So we write the games once, as widgets. The WooCommerce plugin is the first place they appear, and the Arcade room inside the game map is the second. Later, a Shopify theme block or a BigCommerce Script Manager entry could show the same games without new widget code.

Each platform then has its own job in the game:

| Building | Platform | What a purchase does |
|---|---|---|
| `clothes_shop` | Shopify | Changes how the player looks (outfit) |
| `pet_shop` | BigCommerce | Adds a companion (a pet that follows the player) |
| `arcade_shop` | WooCommerce + widgets | Unlocks something to play (a cartridge, then 1 credit per play) |

### The whole flow

```
Game map ── enter arcade_shop ──▶ WooCommerce store (shop_link?shop_session_id=…)
                                    │
                                    ├─ plugin job 1: save shop_session_id in WC()->session
                                    │    checkout → order meta → webhook → Laravel
                                    │    → snake_cartridge added to inventory, credits −, Reverb broadcast
                                    │
                                    └─ plugin job 2: Snake product page shows the Snake widget
                                         <div class="meoportfolious-snake-game" data-widget-id="snake" data-shop-session="…">
                                         <script src="{WIDGETS_URL}/modern-widgets/snake.js">  ← Lambda
                                         widget → GET /api/arcade/status → locked / unlocked
                                         widget → POST /api/arcade/play  → 1 credit, game starts

Phase 2: Arcade room in the game map → one cabinet per owned cartridge → the same widget with data-game-session
```

What the player experiences:

1. They walk into the Arcade on the map. It opens the WooCommerce store, the same way the other shops open.
2. Each cartridge product page shows its game, locked, with the message "Buy the cartridge to play".
3. They buy the Snake cartridge. The credits HUD in the game goes down (Reverb). The thank-you page links back to the game page.
4. The Snake widget is now unlocked. "Play (1 credit)" takes 1 credit and starts the game.
5. Phase 2: back on the map, the Arcade room has a Snake cabinet that opens the same widget.

### Blocker to fix first: every item is treated as an outfit

The game treats every purchase as an outfit today:

- `useEcho.tsx` sets `equipped_item_slug` to the **last inventory item's** `sprite_key`.
- `MainScene.tsx` uses that key as the player's texture.

So buying a cartridge would turn the player into a cartridge. Items need a **kind**:

- Backend:
  - add an `items.kind` column (string, default `outfit`);
  - add it to `Item::$fillable`;
  - make sure the shop, item and game-session responses include it.
- Frontend:
  - only `kind === 'outfit'` changes the player texture;
  - `cartridge` items show up only in the Arcade;
  - BigCommerce's `pet` gets its own follower.

### Who the widget is playing for

The widget runs in two places, and identifies the player differently in each:

| Where the widget runs | What it knows | Header it sends | How the backend finds the game session |
|---|---|---|---|
| Arcade room in the game (phase 2) | The game session id | `X-Game-Session` | Directly |
| WooCommerce product page | Only the shop session id, which the plugin reads from `WC()->session` | `X-Shop-Session` | Through the shop session, which must still be open (`closed_at` null) and belong to the Arcade shop |

- Today `ResolveShopSession` needs **both** headers. The store page only has the shop session, so the arcade endpoints use their own small lookup (Part 4).
- A shop session id is a random UUID that is only good while the session is open. That's the same trust checkout already relies on.
- **Check this:** if the game closes the shop session (`DELETE /api/shop-session`) while the player is still on the store, playing on the store stops working until they come back in from the game. Check when the game calls that endpoint.

### Ideas kept for later

These are not part of this plan.

- Shops whose purchase changes the world:
  - `tool_shop`: an axe or pickaxe opens paths blocked by trees or rocks.
  - `key_shop`: a key opens a fenced area.
  - `fishing_shop`: fish at the lake.
  - `boat_shop`: reach an island.
  - `furniture_shop`: fill `my_house`.
  - `garden_shop`: plants that grow.
  - `paint_shop`: recolour buildings.
  - `hat_shop`: a hat on top of any outfit.
  - `trail_shop`: a particle trail.
  - `record_shop`: a jukebox.
  - `weather_shop`: change the weather.
  - `post_office`: a letter in the mailbox.
- Needs quantities first: `potion_shop`, because those items get used up.
- Later, more widgets on other platforms: a Shopify theme block or BigCommerce script that shows a game.

---

## Part 2: WooCommerce integration (orders)

### How REVIEWS.io does it (local code)

| Path | Where | What it does |
|---|---|---|
| WordPress plugin | `Reviews/WooCommercePlugin` (`woocommerce-reviews.php`) | Settings page (Store ID + API key). Sends orders with `wp_remote_post` on `woocommerce_order_status_completed`. Puts the widget scripts on the store with `wp_enqueue_script` / `wp_add_inline_script` / shortcodes. |
| "WooCommerce API" connector | `reviews-dashboard` `PlatformsController@postWooCommerceApi` + `WoocommerceAPIController` | Sends the merchant to `{store}/wc-auth/v1/authorize`. WooCommerce POSTs the consumer key and secret back. REVIEWS creates an `order.updated` webhook through `wc/v3/webhooks`. |

We take a bit from each:

- **The connector's flow:** wc-auth → webhook → job → handler. It matches your Shopify and BigCommerce code.
- **A plugin like REVIEWS's:** a settings page with a **"Connect to MeoPortfolious"** button that starts the wc-auth flow. It also ties orders to the player and puts the widgets on the store (Part 3).
- **Two gaps in REVIEWS that we close:**
  - REVIEWS never checks `X-WC-Webhook-Signature`. We check it.
  - REVIEWS stores the keys in plain text. We store them `encrypted`.

### What's different from Shopify and BigCommerce

| Piece | Shopify | BigCommerce | WooCommerce |
|---|---|---|---|
| Store identity | `shop_domain` | `store_hash` | `store_url`, normalised (e.g. `https://gilson-store-wp.ddev.site`). Webhooks send it in `X-WC-Webhook-Source`. |
| Install | OAuth + HMAC + state | Auth callback, then token exchange | Plugin "Connect" → `wc-auth/v1/authorize` → WooCommerce POSTs `consumer_key`/`consumer_secret` to our callback |
| API auth | Access token | `X-Auth-Token` | HTTP Basic with consumer key and secret (over HTTPS) |
| Webhook trust | `X-Shopify-Hmac-Sha256` | Our own `X-Webhook-Secret` | `X-WC-Webhook-Signature` = `base64(hmac_sha256(rawBody, secret))`, with the secret we set when we create the hook |
| Webhook body | Whole order | Order id only | Whole order (the same as `GET wc/v3/orders/{id}`) |
| Tag the player | Cart attribute → `note_attributes` | Cart id saved on the shop session | Plugin → order meta → `meta_data` in the webhook |
| "Paid" | `orders/create` | `status_id` in [2, 3, 8, 9, 10, 11] | `status` in `processing` or `completed` |
| Order ids | Unique everywhere | Small per store, so prefixed | Small per store, so saved as `{host}:{id}` |
| Money | `"199.99"` | `"12.0000"` | `"12.00"`, turned into 1200 by the same `castTotalPrice()` |
| Uninstall | `app/uninstalled` webhook | Signed uninstall callback | No callback. See step 8. |

### File map (one to one with the BigCommerce files)

| BigCommerce file | New WooCommerce file |
|---|---|
| `BigCommerceInstall` + migration + factory | `WooCommerceInstall` + `create_woo_commerce_installs_table` + factory |
| `Concerns/VerifiesBigCommerceRequests` | `Concerns/VerifiesWooCommerceRequests` |
| `BigCommerceController` (auth, load, uninstall, orderWebhook, linkCart) | `WooCommerceController` (connect, authCallback, authReturn, orderWebhook) |
| `BigCommerceActionsController` | `WooCommerceActionsController` (apiRequest, setupWebhooks) |
| `bigcommerce:setup-webhooks` | `woocommerce:setup-webhooks {store_url}` |
| Script Manager snippet + `external_cart_id` | MeoPortfolious WordPress plugin (no new column) |
| `ProcessBigCommerceWebhookJob` | `ProcessWooCommerceWebhookJob` |
| `Handlers/BigCommerce/OrderPaid` + interface | `Handlers/WooCommerce/OrderPaid` + `WooCommerceWebhookHandlerInterface` |
| 4 BigCommerce test files | `WooCommerceAuthTest`, `WooCommerceSetupWebhooksTest`, `WooCommerceOrderWebhookTest` |

### Step 1: Config

```php
// config/services.php
'woocommerce' => [
    'app_name' => env('WOOCOMMERCE_APP_NAME', 'MeoPortfolious'),
],
```

- There's no client id or secret. WooCommerce creates a separate key pair for each store.
- The webhook secret is random for each install and is saved on the install row.

### Step 2: The install table

```php
Schema::create('woo_commerce_installs', function (Blueprint $table) {
    $table->id();
    $table->string('store_url')->unique();
    $table->string('connect_nonce')->nullable();
    $table->text('consumer_key')->nullable();
    $table->text('consumer_secret')->nullable();
    $table->text('webhook_secret')->nullable();
    $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
    $table->timestamps();
});
```

- Model `WooCommerceInstall`:
  - casts `consumer_key`, `consumer_secret` and `webhook_secret` to `encrypted`;
  - lists them in `$hidden`;
  - has a `shop()` belongsTo.
- `Shop` gets `wooCommerceInstall(): HasOne`.
- Add a helper that normalises the store URL:

```php
public static function normaliseUrl(string $url): string
{
    return rtrim(strtolower($url), '/');
}
```

### Step 3: Connect (started from the plugin)

WooCommerce's auth endpoint takes `app_name`, `scope`, `user_id`, `return_url` and `callback_url`. When the merchant approves:

- WooCommerce POSTs JSON `{key_id, user_id, consumer_key, consumer_secret, key_permissions}` to `callback_url`, server to server;
- then it sends the merchant's browser to `return_url`.

```php
// routes/web.php
Route::get('woocommerce/connect', [WooCommerceController::class, 'connect'])->name('woocommerce.connect');      // ?store_url=…
Route::get('woocommerce/return', [WooCommerceController::class, 'authReturn'])->name('woocommerce.return');

// routes/api.php (no CSRF, same as shopify/order_create)
Route::prefix('woocommerce')->name('woocommerce.')->controller(WooCommerceController::class)->group(function () {
    Route::post('/auth-callback', 'authCallback')->name('auth-callback');
    Route::post('/order', 'orderWebhook')->name('order');
});
```

1. **The plugin's "Connect to MeoPortfolious" button** links to `{MEOPORTFOLIOUS_URL}/woocommerce/connect?store_url={home_url()}`.
2. **`connect()`**
   - Validate `store_url`.
   - `updateOrCreate` the install with a random `connect_nonce`.
   - Redirect to:
     `{store_url}/wc-auth/v1/authorize?app_name=…&scope=read_write&user_id={nonce}&return_url=route('woocommerce.return')&callback_url=route('woocommerce.auth-callback')`
   - The nonce plays the same part as Shopify's `state`. REVIEWS uses `user_id` for the same reason.
   - `read_write` is there because creating webhooks needs write access (REVIEWS asks for it too).
3. **`authCallback()`**
   - Find the install where `connect_nonce` equals `user_id`. If there's none, answer 403.
   - Save the keys and clear the nonce.
   - Set `webhook_secret = Str::random(64)`.
   - Link the first shop whose `config->provider` is `woocommerce`, and set its `shop_link` to the store URL. This is the same rule as BigCommerce.
   - Call `setupWebhooks($install, deleteFirst: true)`.
   - Answer 200.
4. **`authReturn()`** redirects to `{store_url}/wp-admin/admin.php?page=meoportfolious&connected=1`. The merchant ends up back on the plugin settings page, which then shows "Connected".

### Step 4: API client and webhooks (`WooCommerceActionsController`)

```php
public const WEBHOOK_TOPICS = ['order.created', 'order.updated'];

public function apiRequest(WooCommerceInstall $install, string $method, string $path, array $data = []): ?array
{
    // Http::withBasicAuth($install->consumer_key, $install->consumer_secret)
    //     ->acceptJson()->send($method, $install->store_url.'/wp-json/wc/v3'.$path, …)
    // log and return null on ConnectionException or ->failed(), like BigCommerce
}

public function setupWebhooks(WooCommerceInstall $install, bool $deleteFirst = false): void
{
    // GET /webhooks?per_page=100 → delete ours (delivery_url === route('woocommerce.order'))
    // POST /webhooks {name, topic, delivery_url: route('woocommerce.order'), secret: $install->webhook_secret, status: 'active'}
}
```

- **Why two topics:**
  - `order.created` fires at checkout, often while the order is still `pending`.
  - `order.updated` fires when the order becomes `processing`.
  - `firstOrCreate` makes the second one a no-op. This is the same reasoning as BigCommerce's created + statusUpdated.
- **No new dependency:** use the `Http` facade with basic auth. Don't add `automattic/woocommerce`.
- **Command:** `woocommerce:setup-webhooks {store_url}` registers the hooks again after the tunnel URL changes.

### Step 5: Tie the order to the player (plugin job 1)

This part of the plugin is shown in full in Part 3. It does two things:

- On any page opened with `?shop_session_id=<uuid>`, it saves the id in `WC()->session`.
- When the order is created, it writes `_meoportfolious_shop_session_id` onto the order. It hooks both classic checkout and **block checkout**, because the local store uses a block theme.

Order meta shows up in the webhook's `meta_data` array, even when the key starts with `_`. That plays the same part as Shopify's `note_attributes`.

### Step 6: Receive the webhook

```php
// Concerns/VerifiesWooCommerceRequests
protected function hasValidWebhookSignature(Request $request, WooCommerceInstall $install): bool
{
    $expected = base64_encode(hash_hmac('sha256', $request->getContent(), (string) $install->webhook_secret, true));

    return hash_equals($expected, (string) $request->header('X-WC-Webhook-Signature', ''));
}
```

`orderWebhook()` has the same shape as `shopifyOrder()`:

1. Log that it arrived, with `X-WC-Webhook-Source`, `X-WC-Webhook-Topic` and `X-WC-Webhook-Delivery-ID`.
2. **Ping:** when a webhook is created, WooCommerce POSTs the form body `webhook_id=N` with no topic. Answer 200 and stop.
3. Find the install by `normaliseUrl(X-WC-Webhook-Source)`. If there's none, answer 404.
4. Check the signature. If it's wrong, answer 403. The install has to be found first, because each store has its own secret.
5. Dispatch `ProcessWooCommerceWebhookJob($install, $topic, $request->json()->all())` and answer 200.

### Step 7: Job + `OrderPaid` handler

- `ProcessWooCommerceWebhookJob` maps `order.created` and `order.updated` to `Handlers\WooCommerce\OrderPaid`.
- The handler follows `Shopify\OrderCreated` step by step:

| Step | WooCommerce field |
|---|---|
| Paid? | `status` in `['processing', 'completed']`. Otherwise log it and return. |
| Player | `meta_data[]` with `key === '_meoportfolious_shop_session_id'` → `ShopSession::where('shop_id', $install->shop_id)->find(...)` |
| Item | `Str::slug(line_items[0].name, '_')` → an `Item` in this shop with that `sprite_key` ("Snake Cartridge" → `snake_cartridge`) |
| Duplicate check | `external_order_id = parse_url(store_url, PHP_URL_HOST).':'.$order['id']`, with `firstOrCreate` + `wasRecentlyCreated` |
| Amount | `castTotalPrice($order['total'])` |
| Payload | Only the fields we use (id, status, total, currency, line item names, quantities). **No billing or shipping data.** |
| Live update | The `GameSessionInventoryUpdated` broadcast, which also unlocks the cabinet in the game |

### Step 8: Uninstall

WooCommerce has no "app uninstalled" callback. For the MVP:

- If the keys are revoked, `apiRequest` gets a 401. Log it.
- WooCommerce turns a hook off on its own after 5 failed deliveries.
- **Later:** the plugin's deactivation hook could call a signed `POST /api/woocommerce/uninstall`.

### Step 9: Seeder

**New shop:**

| Field | Value |
|---|---|
| `sprite_key` | `arcade_shop` |
| `provider` | `woocommerce` |
| `shop_link` | `null` (the auth callback fills it in) |
| `position` | Its own spot on the map |

It needs an `arcade_shop` building sprite and atlas.

**Items:** `snake_cartridge` and `breakout_cartridge`, both `kind => 'cartridge'`. Each `sprite_key` must be the slug of the WooCommerce product name.

**Widgets:** these rows go in the `widgets` table (Part 4).

### Step 10: Tests (Pest, `Http::fake()`, sync queue)

**`WooCommerceAuthTest`**
- `connect` saves a nonce and redirects to `/wc-auth/v1/authorize` with the right parameters.
- The callback with the right nonce saves the encrypted keys, links the shop and registers both webhooks.
- The callback with an unknown nonce answers 403.

**`WooCommerceSetupWebhooksTest`**
- It deletes only our old hooks and creates both topics with the install's secret.
- It fails for an unknown store.

**`WooCommerceOrderWebhookTest`**
- A paid order with the meta:
  - adds the cartridge;
  - takes off the credits;
  - saves `{host}:{id}`;
  - broadcasts.
- Created + updated for the same order is recorded only once.
- A `pending` order is skipped.
- These orders are also skipped:
  - an order without the meta;
  - an order whose session is from another shop;
  - an order with an unknown product.
- A wrong signature answers 403. An unknown source answers 404.
- A ping answers 200 and queues nothing.

Run them, then `vendor/bin/pint --dirty --format agent`.

---

## Part 3: The MeoPortfolious WordPress plugin

This copies `reviewscouk-for-woocommerce`: one main file plus a few includes. It goes in its own small repo, `meoportfolious-for-woocommerce`. For local testing, copy it into `~/gilson-store-wp/wp-content/plugins/`.

```
meoportfolious-for-woocommerce/
  meoportfolious-for-woocommerce.php   header, HPOS compatibility, loads the includes
  includes/settings-page.php           Settings → MeoPortfolious
  includes/orders.php                  job 1: tie the order to the player
  includes/widgets.php                 job 2: put the game widgets on the store
```

### Settings page (like REVIEWS's Settings → REVIEWS.io)

| Field | What it's for |
|---|---|
| MeoPortfolious URL | Where Laravel is. The Connect button and the API calls use it. |
| Widgets URL | Where the Lambda is, e.g. `https://…/modern-widgets/` |
| Connect to MeoPortfolious | A button that starts step 3. After `?connected=1` it shows "Connected". |
| Floating arcade widget | On/off (optional, later) |

### Job 1: tie the order to the player (`includes/orders.php`)

```php
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', MEOPORTFOLIOUS_PLUGIN_FILE, true);
    }
});

add_action('template_redirect', function () {
    $id = isset($_GET['shop_session_id']) ? sanitize_text_field(wp_unslash($_GET['shop_session_id'])) : '';
    if ($id !== '' && wp_is_uuid($id) && function_exists('WC') && WC()->session) {
        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }
        WC()->session->set('meoportfolious_shop_session_id', $id);
    }
});

function meoportfolious_shop_session_id(): ?string
{
    return function_exists('WC') && WC()->session ? WC()->session->get('meoportfolious_shop_session_id') : null;
}

function meoportfolious_tag_order($order): void
{
    $id = meoportfolious_shop_session_id();
    if ($id) {
        $order->update_meta_data('_meoportfolious_shop_session_id', $id);
    }
}
add_action('woocommerce_checkout_create_order', 'meoportfolious_tag_order');                  // classic checkout
add_action('woocommerce_store_api_checkout_update_order_meta', 'meoportfolious_tag_order');   // block checkout
```

### Job 2: put the game widgets on the store (`includes/widgets.php`)

This works the way the REVIEWS plugin adds the rating snippet and the floating widget.

- **Product field:** on the product edit screen (General tab), add an **"Arcade game"** select: none, `snake`, `breakout`.
  - Show it with `woocommerce_product_options_general_product_data`.
  - Save it as `_meoportfolious_widget_id` with `woocommerce_process_product_meta`.
- **Product page:** on `woocommerce_after_single_product_summary`, if the product has a widget id, print the container and enqueue that game's script:

```php
add_action('woocommerce_after_single_product_summary', function () {
    $widgetId = get_post_meta(get_the_ID(), '_meoportfolious_widget_id', true);
    if (! $widgetId) {
        return;
    }
    printf(
        '<div class="meoportfolious-%1$s-game" data-widget-id="%1$s" data-shop-session="%2$s"></div>',
        esc_attr($widgetId),
        esc_attr((string) meoportfolious_shop_session_id())
    );
    wp_enqueue_script('meoportfolious-'.$widgetId, trailingslashit(get_option('meoportfolious_widgets_url')).$widgetId.'.js', [], null, true);
}, 5);
```

- **Shortcode:** `[meoportfolious_game id="snake"]` prints the same div + script, so a game can go on any page. This is like the REVIEWS plugin's shortcodes.
- **Thank-you page:** on `woocommerce_thankyou`, for each cartridge in the order, show "Your cartridge is ready → Play Snake", linking to the product page.
- **Floating widget (later):** a small `arcade-hud` widget in `wp_footer` that shows the player's credits and the cartridges they own. This is like REVIEWS's floating widget.

---

## Part 4: The game widgets (modern widgets on AWS Lambda)

### How REVIEWS.io does it (local code)

**Source: `reviews-reactwidgets`**
- One folder per widget: `src/<Name>Widget/index.tsx` + `Widget.tsx`, plus shared code in `src/shared/`.
- `mountWidget(<Widget />, 'floating-widget')` does three things:
  - finds `.reviews-io-<name>`;
  - reads its `data-*` attributes;
  - mounts React once, then marks the element with `data-mounted`.
- The build makes one self-contained bundle per widget (Laravel Mix). API URLs are baked in at build time.
- `build-modern-widgets.sh` copies the bundles into widgetengine, keeping the previous file as `<w>--old.js`.

**Server: `reviews-widgetengine`**
- One Lambda (Serverless Framework, `nodejs24.x`) behind API Gateway on `/` and `/{proxy+}`.
- It's an Express app wrapped in `serverless-http`. `routes.js` sends `/modern-widgets/<w>.js` and the preview pages.
- Deploys are manual (`serverless deploy --stage=…`). Cloudflare caches in front.

**Embed and backend**
- Embed: `<div class="reviews-io-floating-widget" data-widget-id="…" data-store-name="…"></div>` + `<script src="…/modern-widgets/floating.js">`. There's no init call.
- Options come from `GET /widget/options?widget_id=…`. `widget-id="TEST"` + `injected-state` skips the API, for previews.

### Our repos

```
meoportfolious-reactwidgets/      (new, mirrors reviews-reactwidgets)  source + build
  src/shared/{helpers/mountWidget.tsx, helpers/getAttributes.ts, api/apiClient.ts, components/Provider.tsx, state/}
  src/SnakeGame/{index.tsx, Game.tsx}
  src/BreakoutGame/{index.tsx, Game.tsx}
  public/{index.html, snake.html, breakout.html}     preview pages
  build-modern-widgets.sh                            copies dist → ../meoportfolious-widgets/modern-widgets

meoportfolious-widgets/           (new, mirrors reviews-widgetengine)  served by AWS Lambda
  app.js            serverless-http(Express)
  routes.js         /modern-widgets/:game.js, /modern-widgets/:game-dist.html
  modern-widgets/   snake.js, snake--old.js, breakout.js …
  serverless.yml    stages: dev, prod
  config/{dev,prod}.json
```

### Widget source (`meoportfolious-reactwidgets`)

- **Mount:** `mountWidget(<SnakeGame />, 'snake-game')` finds `.meoportfolious-snake-game` and reads:
  - `data-widget-id` (required);
  - `data-game-session` (when it runs inside the game);
  - `data-shop-session` (when it runs on the WooCommerce store);
  - `lang`.
- **Provider:**
  - fetches `GET {API}/widget/options?widget_id=snake`;
  - merges the options with the attributes in a Zustand store;
  - has an axios interceptor that sends `X-Game-Session` or `X-Shop-Session`, whichever the attributes have.
- **States the widget shows:**

| State | When | What it shows |
|---|---|---|
| No player | Neither session attribute is set (e.g. pasted on another site) | "Play this in MeoPortfolious" |
| Locked | `GET /api/arcade/status` → `owned: false` | "Buy the cartridge to play" |
| Ready | `owned: true`, `credits >= 1` | "Play (1 credit)" |
| No credits | `owned: true`, `credits < 1` | "No credits left" |
| Playing | `POST /api/arcade/play` answered 200 | The game, and at the end "Play again (1 credit)" |

- **Test mode:** `data-widget-id="TEST"` + `data-injected-state='{…}'` skips the API, for preview pages and Playwright.
- **Canvas, not Phaser:** each game is plain `<canvas>` + `requestAnimationFrame` inside a React component.
  - Each bundle already carries its own React (about 0.5–1 MB, the same as REVIEWS).
  - Phaser would add about 1 MB more to every game.
- **Build tool:** Vite with one IIFE build per game. A small script loops over the games.
  - The output is the same shape as REVIEWS: `dist/<game>.js`, self-contained, with no lazy chunks.
  - `VITE_API_URL` is baked in at build time.

### Server (`meoportfolious-widgets`, AWS Lambda)

```yaml
# serverless.yml
service: meoportfolious-widgets
provider:
  name: aws
  runtime: nodejs24.x
  memorySize: 256
  region: eu-west-2
  environment:
    ENV: ${sls:stage}
functions:
  app:
    handler: app.handler
    events:
      - http: { path: /, method: ANY, cors: true }
      - http: { path: /{proxy+}, method: ANY, cors: true }
```

```js
// app.js
const serverless = require('serverless-http');
const app = require('./server');                  // express() + compression() + cors() + routes
module.exports.handler = serverless(app);

// routes.js
const GAMES = ['snake', 'breakout'];
router.get('/modern-widgets/:game.js', (req, res) => {
  if (!GAMES.includes(req.params.game)) return res.sendStatus(404);
  res.set('Cache-Control', 'public, max-age=300');
  res.sendFile(path.join(__dirname, 'modern-widgets', `${req.params.game}.js`));
});
```

- **Allowlist:** only the games in a fixed list are served, as REVIEWS hard-codes its routes. A path can never read any other file.
- **Caching:** a 5-minute `Cache-Control`, so a deploy shows up without a manual purge.
- **Rollback:** copy `<game>--old.js` back and deploy again.
- **Deploy:** `serverless deploy --stage=dev`, run by you with your own AWS credentials. The API Gateway URL is enough to start. A custom domain can come later.

### Backend additions (this repo)

| Piece | Mirrors | Details |
|---|---|---|
| `widgets` table + `Widget` model | REVIEWS widget options by `widget_id` | `id` (string key, e.g. `snake`), `name`, `options` json (speed, colours), `item_id` (nullable FK to the cartridge item), `active`. `Widget::CREDITS_PER_PLAY = 1`, the same style as `GameSession::INITIAL_CREDITS`. |
| `GET /api/widget/options?widget_id=` | `/widget/options` | Public. Returns `options` for an active widget, otherwise 404. |
| `GET /api/arcade/status?widget_id=` | — | Needs a player. Returns `{owned, credits}`. `owned` is true when the widget has no `item_id`, or the player's inventory has that item. |
| `POST /api/arcade/play` | `/widget/survey-submission` | Needs a player, plus `throttle`. Body `{widget_id}`. Answers 403 if the cartridge isn't owned, 422 if credits < 1. Otherwise takes 1 credit and broadcasts `GameSessionInventoryUpdated`, so the HUD in the game updates even while the player is on the store. |
| Seeder | — | `snake` → `snake_cartridge`, `breakout` → `breakout_cartridge` |
| CORS | `AddResponseHeaders` preflight cache | `config/cors.php`: allow the WooCommerce store's origin and the game's origin, and set `max_age` (e.g. 86400) |

**Finding the player** (`ArcadeController`, a private method):

1. With `X-Game-Session`: the game session, if it hasn't expired.
2. With `X-Shop-Session`: the shop session, which must be open and must belong to the shop whose `config->provider` is `woocommerce`. Then its game session, if that hasn't expired.
3. With neither: answer 401.

Don't change `ResolveShopSession`. Shopify checkout uses it and needs both headers.

**Taking the credit:**
- Do it in one query:
  - `GameSession::whereKey($id)->where('credits', '>=', 1)->decrement('credits')`
  - If no row was changed, answer 422.
- That way two quick clicks can't both spend the last credit.
- The existing `deductCredits()` has no "not below zero" guard, so the arcade can't use it.

**Tests (`ArcadeTest`):**
- A play with `X-Game-Session` takes 1 credit and broadcasts.
- A play with an open `X-Shop-Session` from the Arcade shop works too.
- A shop session that is closed, or from another shop, is rejected.
- No cartridge answers 403.
- 0 credits answers 422 and changes nothing.
- An unknown or inactive widget answers 404.
- With no headers, the answer is 401.
- `status` reports `owned` and `credits` correctly.

### Game frontend (`meoportfolious-game`)

- **Phase 1:**
  - The `arcade_shop` building on the map opens `shop_link?shop_session_id=…`, like the other shops. No new frontend code is needed for that.
  - Only `kind === 'outfit'` changes the player texture (Part 1).
- **Phase 2: Arcade room**
  - Add an `arcade_shop` entry in `shopInteriors.ts`, with one cabinet interaction per game: `{ kind: 'arcade', game: 'snake', prompt: 'Press O to play (1 credit)' }`.
  - A cabinet only works if the inventory has that game's cartridge. Otherwise the prompt says "Buy the cartridge in the Arcade store".
  - When a cabinet is opened:
    1. Show an overlay with `<div class="meoportfolious-snake-game" data-widget-id="snake" data-game-session="{id}">`.
    2. Inject the script once.
    3. Pause the Phaser scene while the overlay is open.

---

## Part 5: Try it locally

1. **Store:** the local store is `~/gilson-store-wp` on DDEV (WordPress 7.0.4, WooCommerce 11.0.1).
   - Run `ddev start`.
   - Copy the plugin into `wp-content/plugins` and activate it.
   - Create the "Snake Cartridge" product with Arcade game = `snake`.
   - Turn on a test payment gateway, so orders reach `processing`.
2. **Widgets:** run `npm run dev` in `meoportfolious-reactwidgets`. Point the plugin's Widgets URL at it, or at the deployed `dev` stage.
3. **Laravel:** run it behind your tunnel, with `APP_URL` set to the tunnel URL.
4. **Connect:** in WordPress, go to Settings → MeoPortfolious and click Connect. Approve, and you land back on the settings page with "Connected".
5. **Full test:**
   1. In the game, enter the Arcade. The Snake page shows the game locked.
   2. Buy the cartridge. The credits HUD goes down.
   3. Go back to the Snake page. It now shows "Play (1 credit)".
   4. Play. The credits go down by 1.

---

## Suggested order

Each step works on its own before the next one starts.

1. `items.kind`: migration, model and API, plus the frontend change so only outfits change the player texture.
2. WooCommerce orders (Part 2, steps 1–10) plus **plugin job 1** and the settings page with Connect. Test end to end: buying a cartridge adds it to the inventory.
3. `meoportfolious-reactwidgets`: the shared `mountWidget`/`Provider`, the Snake game and a preview page (TEST mode, no API yet).
4. Backend: the `widgets` table and the `options`, `status` and `play` endpoints, plus CORS and `ArcadeTest`.
5. `meoportfolious-widgets`: Express + Lambda, deploy the `dev` stage.
6. **Plugin job 2:** the product field, the product page widget, the shortcode and the thank-you link.
7. Phase 2: the Arcade room in the game, then the second game (Breakout).
8. Later: the floating `arcade-hud` widget, and games on Shopify or BigCommerce pages.

## Open questions

- Two widget repos (a straight copy of REVIEWS) or one?
- Which AWS region and domain for the Lambda?
- Where will the WooCommerce store be hosted for real visitors? Shopify and BigCommerce host themselves; WordPress doesn't.
- When does the game close a shop session (`DELETE /api/shop-session`)? Playing on the store depends on it staying open.
