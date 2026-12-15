# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Laravel 13 (PHP 8.3) app for the KRISAL HANDICRAFT store: a Filament 5.11 admin panel at `/admin` plus a JSON storefront API at `/api/v1`. `AGENTS.md` holds the same guidance for other agents; keep the two in sync. Note that `README.md`, `AGENTS.md` and `docs/services.md` still say "there is no API here" — that predates the API work and is out of date.

## Commands

```bash
composer dev                                  # php artisan dev: server on :8000, queue worker
composer test                                 # config:clear, then php artisan test
php artisan test --filter=test_name           # single test (or pass a file path)
vendor/bin/pint                               # format; --test to check only
```

Check before finishing: `php artisan migrate` → `vendor/bin/pint` → `composer test`.

- `php artisan test` emits `laravel/pao` JSON, not normal PHPUnit text.
- Tests run on in-memory SQLite (`phpunit.xml`); the working `.env` points at a MySQL DB with real data.
- No CI, no JS lint/typecheck.

## Hard rules

- **Never** run `migrate:fresh`, `migrate:refresh`, `migrate:reset` or `db:wipe` unless explicitly asked. Migrations are additive with a real `down()`.
- Don't replace `.env` with `.env.example`.
- Don't install Laravel Boost (`boost:install` would overwrite this file).
- Never hardcode the USD→NPR rate (135 default). `App\Services\CurrencyConverter` (memoized singleton) is the only reader of `store_settings.usd_to_npr_rate`.

## Architecture

### Admin panel (Filament)
- No npm, Vite or Tailwind build: CSS/JS are plain files in `public/` linked directly. Admin panel overrides live in `public/css/admin.css` (loaded via a `HEAD_END` render hook in `AdminPanelProvider`). Filament's own precompiled CSS has no Tailwind utilities, so custom Blade must use inline styles or `fi-*` classes.
- Panel `admin` configured in `app/Providers/Filament/AdminPanelProvider.php`; auto-discovers `app/Filament/{Resources,Pages,Widgets}`. Generate with `php artisan make:filament-*`, don't register manually.
- Each resource folder splits into `Schemas/` (forms/infolists), `Tables/`, and `Pages/`.
- Filament routes are vendor routes: `route:list --except-vendor` won't show `/admin`.
- `composer install/update` runs `filament:upgrade`; expect Filament file churn after dependency updates.

### Storefront API
- `routes/api.php`, prefix `api/v1` set in `bootstrap/app.php`. Static product paths must stay above `/products/{idOrSlug}`.
- Request flow: `Http/Requests/Api` (validation) → thin controller in `Http/Controllers/Api` → `app/Services` → `Http/Resources/Api`.
- Every response goes through `App\Support\ApiResponse` (adds `source: LARAVEL_API`). All exceptions render via `App\Support\ApiErrorRenderer` (registered in `bootstrap/app.php`) so the error contract is identical everywhere; add new exception mappings there (e.g. `ApiConflictException` → 409).
- Rate limiters (`api`, `checkout`, `newsletter`, `contact`, `order-lookup`, ...) are defined in `AppServiceProvider`; `api` applies to every route.
- Public catalog GETs (products, categories, collections, reviews, pages, the static part of `/bootstrap`) are cached by `App\Support\CatalogCache` under a version key and get an ETag (`ApiCacheHeaders` middleware answers 304; everything else is `no-store`). `StorefrontCacheObserver` bumps the version after commit; a new model that feeds a public endpoint must be added to its list in `AppServiceProvider`, and query-builder writes to such data must call `CatalogCache::bump()` (see `docs/performance.md`).
- All storefront endpoints are routed; full contract in `docs/api.md`, deployment in `docs/deployment.md`.
- Shoppers authenticate with Sanctum bearer tokens on the `customer` guard (`App\Models\Customer`); staff `User`s and `/admin` never use it. Cart/wishlist owner = Bearer customer, else `X-Guest-Token` (`App\Support\Requester`). Use `auth('web')` explicitly when you need the staff user (the default guard is `customer` under `auth:customer`).
- Online payment gateways are not implemented; orders stay `payment_status = pending` until staff update them.

### Domain
- `pages` holds the storefront's About and policy pages (rich text, edited under Content → Pages). The rows come from the migration and each `slug` is a storefront route, so they can't be created or deleted in the admin.
- Models use PHP attributes (`#[Fillable]`, `#[Hidden]`), not `$fillable`/`$hidden`. Enums in `app/Enums`.
- Money: USD amount plus optional whole-rupee NPR override; effective NPR = override, else converted. Use the `effective_*_npr` accessors. See `docs/currency.md`.
- Services to reuse rather than reimplement: `CurrencyConverter`, `OrderReferenceGenerator` (call inside the order-creating transaction), `StockService`, `OrderPricingService` — contracts in `docs/services.md`.
- `ProductObserver` logs manual stock edits as `StockMovement`s.
- Sizes are the sellable variants (own `price`, `price_npr`, `stock_quantity`). A product with sizes is priced and stocked per size, and its own price/stock columns are derived (lowest price, summed stock) by `Product::syncFromSizes`; never edit them directly. `Product::variant($size)` resolves a cart line's size; a product without sizes uses its own columns. `ProductSize` logs manual size stock edits.
- `Model::preventLazyLoading()` is on outside production: every list/view/API path must eager-load what it shows.

### Data
- `php artisan db:seed` runs StoreSettings → Catalog → Content → AdminUser seeders; all idempotent (`updateOrCreate`) and copy bundled images to the `public` disk.
- Sources: `database/seeders/data/catalog.json`, `content.json`, `images/`.
- `AdminUserSeeder` requires `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` in `.env` (no default password).
- `DemoOrdersSeeder` is local-only and not called by `DatabaseSeeder`.
- `php artisan shop:purge-qa-data` lists QA-TEST rows (name `QA-TEST…` / email `qa-test…`); `--force` deletes them and restores the stock their orders took.
- `php artisan storage:link` is needed for uploaded images.

## Testing

- PHPUnit 12 (not Pest), extend `Tests\TestCase`, add `RefreshDatabase` when touching the DB.
- Filament tests: `Filament::setCurrentPanel(Filament::getPanel('admin'))`, then `Livewire::test(Page::class)`.
- API tests live in `tests/Feature/Api`.

## Docs

`docs/currency.md`, `docs/decisions.md` (decision records), `docs/schema.md` (ER model), `docs/services.md` (service contracts).
