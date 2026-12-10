# MeoPortfolious Backend

The Laravel API behind [MeoPortfolious](https://meoportfolious-game.pages.dev/), an interactive 2D portfolio game. It manages anonymous game sessions, connects the game's shops to a Shopify store, processes incoming order webhooks and updates the player's inventory and credits in real time.

| Repository | What it holds |
|---|---|
| [meoportfolious-game](https://github.com/Gilson96/meoportfolious-game) | The React and Phaser front end |
| **meoportfolious-backend** (this repo) | API, webhooks, queues and broadcasting |
| [meoportfolious-assets](https://github.com/Gilson96/meoportfolious-assets) | Sprites, atlases and layouts the game loads |

## What it does

- **Game sessions:** `POST /api/game-session` creates an anonymous session with starter credits, a starter item and a one-hour expiry. The frontend stores the session id and sends it with every later request in the `X-Game-Session` header, which the `ResolveGameSession` middleware resolves.
- **Shops and items:** lists the game's shops and their purchasable items (outfits and pets), with texture and atlas URLs pointing at the assets repo.
- **Shop sessions:** opening a shop creates a short-lived shop session with a signed purchase token, tying a checkout to one player. A cart purchase with a missing or wrong token is rejected with a 403.
- **Shopify integration:** order webhooks are verified, queued and processed by a dedicated handler. Each confirmed order is recorded once, adds the purchased item to the player's inventory and deducts credits.
- **Real time:** `GameSessionInventoryUpdated` is broadcast on the public channel `game-session.{id}` through Laravel Reverb, so the game updates its inventory and credits instantly.
- **Contact form:** `POST /api/contact` sends an email, rate limited to 5 requests per minute.

## Architecture

```
Shopify store
      | order webhook
      v
ShopifyController: verify the HMAC signature
      |
      v
ProcessShopifyWebhookJob (queued)
      |
      v
OrderCreated handler: skip duplicate orders, record the order,
                      add the item to the inventory, deduct credits
      |
      v
GameSessionInventoryUpdated (broadcast through Laravel Reverb, channel game-session.{id})
      |
      v
Game client updates live
```

Key pieces:

- `app/Http/Controllers/`: one controller per resource, plus the Shopify integration (`ShopifyController`, `ShopifyActionsController`) alongside `GameSessionController`, `ShopSessionController`, `ShopController`, `AboutMeController`, `ShopInfoController` and `ContactController`.
- `app/Jobs/`: `ProcessShopifyWebhookJob` (queued).
- `app/Handlers/Shopify/`: `OrderCreated`, which processes a confirmed order.
- `app/Http/Middleware/`: `ResolveGameSession` and `ResolveShopSession`.
- `app/Console/Commands/`: `SyncShopifyProducts` and `LinkShopifyProduct`.
- `database/seeders/`: shops, items and the portfolio's "About me" and info-board content.

## Security

- **Webhook signature:** Shopify webhooks are verified with an HMAC-SHA256 signature using constant-time comparison (`hash_equals`). This checks that the request came from Shopify and wasn't tampered with.
- Shopify uses an OAuth install flow.
- **Duplicate protection:** each order is stored against a unique external order id, so a webhook that is delivered twice is ignored.
- **Purchase token:** purchases are tied to a signed per-shop-session token, so a purchase request must belong to a valid shop session. Sessions expire after an hour.

## API overview

| Method | Path | Purpose |
|---|---|---|
| POST | `/api/game-session` | Create a game session |
| GET / PATCH | `/api/game-session` | Read the session / spend credits |
| GET | `/api/shop`, `/api/shop/{shop}` | List shops / show one |
| POST | `/api/shop/{shop}/session` | Open a shop session |
| GET / DELETE | `/api/shop-session` | Read / close the shop session |
| GET | `/api/item/{item}` | Show an item |
| POST | `/api/contact` | Send a contact message |
| POST | `/api/shopify/order_create`, `/app_uninstalled`, `/cart/buy` | Shopify webhooks and cart purchase |

## How it was built

This is an AI-assisted project. I designed the architecture across the three repositories and used AI tools to help with parts of the implementation and pixel-art generation.

## Tech stack

PHP 8.3+, Laravel 13, Laravel Reverb (WebSockets), database queues, Pest, Laravel Pint, SQLite for local development. Deployed on Laravel Cloud.

## Getting started

Requirements: PHP 8.3 or newer, Composer, Node.js.

```bash
composer run setup      # install dependencies, create .env, generate the key, migrate, build assets
php artisan db:seed     # shops, items and portfolio content
composer run dev        # app server, queue worker, Reverb, logs and Vite
```

Then point the game's `/api` proxy at `http://localhost:8000`.

### Environment

Copy `.env.example` to `.env`. The main settings are:

| Variable | Purpose |
|---|---|
| `APP_URL` | Public URL of this API |
| `ASSETS_URL` | Base URL of the assets repo (GitHub Pages) |
| `CORS_ALLOWED_ORIGINS` | Comma-separated front-end origins |
| `DB_CONNECTION` | `sqlite` locally, a hosted database in production |
| `QUEUE_CONNECTION` | `database` by default |
| `BROADCAST_CONNECTION` | `reverb` in production, `log` for simple local runs |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Reverb server and client settings |
| `SHOPIFY_CLIENT_ID`, `SHOPIFY_OLD_SECRET` | Shopify app credentials. `SHOPIFY_OLD_SECRET` is the secret of the old Shopify app, and it is the value used to verify webhook signatures |

## Testing

```bash
composer test
```

The Pest suite has 112 tests. It covers game and shop sessions, item and shop endpoints, Shopify authentication, HMAC verification, order, cart and uninstall webhooks, product sync and linking, About and shop info content and the inventory broadcast.

## Author

Gilson de Almeida, Software Engineer based in the UK.
[LinkedIn](https://www.linkedin.com/in/gilson-de-almeida) | [GitHub](https://github.com/Gilson96)
