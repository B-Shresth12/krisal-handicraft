# AGENTS.md

Laravel 13 admin app for the KRISAL HANDICRAFT store (PHP 8.3, Filament 5.11,
no npm/Vite). The Filament panel is the whole application: there is no
public storefront and no API in this repository.

## Commands

- `composer dev` — starts `php artisan dev`: web server on http://localhost:8000, database queue worker together.
- `composer test` — clears config, then runs `php artisan test`. Tests use in-memory SQLite (`phpunit.xml`), not the local DB.
- `php artisan test tests/Feature/ExampleTest.php` or `php artisan test --filter=test_name` — run a single test.
- `vendor/bin/pint` — format PHP; use `vendor/bin/pint --test` to check. There is no composer lint script.
- No npm, Vite or Tailwind build: CSS/JS are plain files in `public/` linked directly. Admin panel overrides live in `public/css/admin.css` (loaded via a `HEAD_END` render hook in `AdminPanelProvider`). Filament's own precompiled CSS has no Tailwind utilities, so custom Blade must use inline styles or `fi-*` classes.
- Typical check before finishing: `php artisan migrate` → `vendor/bin/pint` → `composer test`.

## Environment and setup

- `.env` is untracked and points at MySQL database `krusal_handicraft`; `.env.example` defaults to SQLite. Do not replace the working `.env` with `.env.example`.
- The local MySQL DB already contains user data. Prefer `php artisan migrate`; never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, or `db:wipe` unless explicitly asked. All migrations are additive with a real `down()`.
- `ADMIN_NAME`, `ADMIN_EMAIL`, and `ADMIN_PASSWORD` are required by `AdminUserSeeder`. There is no default admin password anywhere.
- `php artisan db:seed` runs `StoreSettingsSeeder`, `CatalogSeeder`, then `AdminUserSeeder`.
- `php artisan storage:link` is required for uploaded images served from the `public` disk.
- `composer setup` is for a fresh checkout (install, key, `migrate --force`).
- `composer install/update` runs `filament:upgrade` via `post-autoload-dump`; expect Filament file changes after dependency updates.

## Structure

- Filament panel `admin` is served at `/admin` and configured in `app/Providers/Filament/AdminPanelProvider.php`. It auto-discovers `app/Filament/{Resources,Pages,Widgets}` under `App\Filament\*`; generate files with `php artisan make:filament-*` instead of registering them manually.
- Providers are registered in `bootstrap/providers.php`, not `config/app.php`.
- `pages` holds the storefront's About and policy pages (rich text, edited under Content → Pages). The rows come from the migration and each `slug` is a storefront route, so they can't be created or deleted in the admin.
- Models use PHP attributes (`#[Fillable]`, `#[Hidden]`) rather than `$fillable`/`$hidden`; follow that pattern for new models.
- Filament resources are split into `Schemas/` (forms) and `Tables/` classes, one folder per entity, with `Pages/` beside them.
- Domain enums live in `app/Enums` (`Currency`, `StockStatus`). Money fields follow USD + optional whole-rupee NPR override: see `docs/currency.md`.
- `App\Services\CurrencyConverter` is a memoized singleton and the only place USD→NPR rates are read. Never hardcode a rate; the single-row `store_settings.usd_to_npr_rate` entry defaults to 135.
- `config/shop.php` holds tunables such as low-stock threshold; `config/countries.php` holds ISO-3166 countries for address forms (`ClientCountry::isoCode()` resolves names).
- `routes/web.php` only defines `/`. Filament routes are vendor routes, so `php artisan route:list --except-vendor` will not show `/admin`.

## Data and seeders

- `database/seeders/data/catalog.json` is the catalog source of truth for seeding products, categories, and collections.
- `database/seeders/data/content.json` and `database/seeders/data/images/` feed `ContentSeeder` (store settings, team, partners).
- Seeders are idempotent (`updateOrCreate`) and copy bundled images into the `public` disk (`catalog/` and `branding/`).
- `DemoOrdersSeeder` is local-only, is never called by `DatabaseSeeder`, and is for demo data.
- `php artisan shop:purge-qa-data` lists QA-TEST rows (name `QA-TEST…` / email `qa-test…`); `--force` deletes them and restores the stock their orders took.

## Testing

- PHPUnit 12 with separate `tests/Unit` and `tests/Feature` suites; extend `Tests\TestCase`. Pest is not used.
- `php artisan test` emits `laravel/pao` JSON for agents, not normal PHPUnit text.
- Add `RefreshDatabase` to tests that touch the database; the example tests do not use it.
- Feature tests drive Filament with `Livewire::test(Page::class)` and set the current panel via `Filament::setCurrentPanel(Filament::getPanel('admin'))`.
- `Model::preventLazyLoading()` is enabled outside production; every list/view screen must eager-load what it displays, and tests should load each page.
- No CI or JS lint/typecheck is configured.

## Instruction files

- `CLAUDE.md` is the old Laravel Boost bootstrap stub. Ignore its `boost:install` step: Boost is not a dependency here, and installing it would replace this file.
