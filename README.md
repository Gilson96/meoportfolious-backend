# MeoPortfolious Backend

The Laravel API behind [MeoPortfolious](https://meoportfolious-game.pages.dev/), an interactive 2D portfolio game. It manages anonymous game sessions, connects the game's shops to real e-commerce stores, receives their order webhooks and pushes the result to the player in real time.

| Repository | What it holds |
|---|---|
| [meoportfolious-game](https://github.com/Gilson96/meoportfolious-game) | The React and Phaser front end |
| **meoportfolious-backend** (this repo) | API, webhooks, queues and broadcasting |
| [meoportfolious-assets](https://github.com/Gilson96/meoportfolious-assets) | Sprites, atlases and layouts the game loads |

## What it does

- **Game sessions:** `POST /api/game-session` creates an anonymous session with starter credits, a starter item and a one-hour expiry. Later calls identify it with a header, handled by the `ResolveGameSession` middleware.
- **Shops and items:** lists the game's shops and their purchasable items (outfits and pets), with texture and atlas URLs pointing at the assets repo.
- **Shop sessions:** opening a shop creates a short-lived shop session with a signed purchase token, tying a checkout to one player.
- **E-commerce integrations:** order webhooks from Shopify, BigCommerce and WooCommerce are verified, queued and processed by dedicated handler classes. A confirmed order adds the item to the player's inventory and deducts credits.
- **Real time:** `GameSessionInventoryUpdated` is broadcast on the public channel `game-session.{id}` through Laravel Reverb, so the game updates its inventory and credits instantly.
- **Contact form:** `POST /api/contact` sends an email, rate limited to 5 requests per minute.

## Architecture

```
Store (Shopify / BigCommerce / WooCommerce)
        | order webhook
        v
Controller: verify signature --> queue job --> Handler: record order, update inventory
                                                   |
                                                   v
                                  GameSessionInventoryUpdated (Reverb)
                                                   |
                                                   v
                                         Game client updates live
```

Key pieces:

- `app/Http/Controllers/`: one controller per resource and per integration (`ShopifyController`, `BigCommerceController`, `WooCommerceController`, `GameSessionController`, `ShopSessionController`, `ContactController`).
- `app/Jobs/`: `ProcessShopifyWebhookJob`, `ProcessBigCommerceWebhookJob`, `ProcessWooCommerceWebhookJob` (queued).
- `app/Handlers/`: webhook handlers behind a shared interface for each platform.
- `app/Http/Middleware/`: `ResolveGameSession` and `ResolveShopSession`.
- `app/Console/Commands/`: `SyncShopifyProducts` and `LinkShopifyProduct`.
- `database/seeders/`: shops, items and the portfolio's "About me" and info-board content.

## Security

- Shopify webhooks are verified with an HMAC-SHA256 signature using constant-time comparison (`hash_equals`).
- BigCommerce webhooks are checked against a shared secret, and signed payloads are verified.
- Shopify and WooCommerce use OAuth install flows.
- Purchases are tied to a signed per-shop-session token, and sessions expire.
- Contact and other public endpoints are rate limited. CORS origins come from configuration.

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
| POST | `/api/bigcommerce/order`, `/cart` | BigCommerce webhook and cart link |
| POST | `/api/woocommerce/auth-callback`, `/order` | WooCommerce OAuth callback and order webhook |

## How it was built

This project is AI-assisted. I designed the architecture across the three repositories using AI to write part of the code and the art.

## Tech stack

PHP 8.3+, Laravel 13, Laravel Reverb (WebSockets), database queues, Pest, Laravel Pint, SQLite for local development. Deployed on Laravel Cloud.

## Getting started

Requirements: PHP 8.3 or newer, Composer, Node.js.

```bash
composer run setup      # install dependencies, create .env, generate the key, migrate, build assets
php artisan db:seed     # shops, items and portfolio content
composer run dev        # app server, queue worker and logs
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
| `SHOPIFY_CLIENT_ID`, `SHOPIFY_OLD_SECRET` | Shopify app credentials (used to verify webhooks) |

Never commit `.env` or real store credentials.

## Testing

```bash
composer test
```

The Pest feature suite covers game and shop sessions, item and shop endpoints, Shopify authentication, HMAC verification, order and cart webhooks, product sync, BigCommerce and WooCommerce orders and setup, the contact form and the inventory broadcast.

## Author

Gilson de Almeida, Software Engineer based in Liverpool.
[LinkedIn](https://www.linkedin.com/in/gilson-de-almeida) | [GitHub](https://github.com/Gilson96)
