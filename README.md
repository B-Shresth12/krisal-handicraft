# KRISAL HANDICRAFT admin

A Laravel 13 + Filament 5.11 administration panel for the KRISAL HANDICRAFT
store. This repository contains the database layer, domain models and services,
and the complete Filament `admin` panel. There is no public storefront and no
API here: the storefront API is written separately by the owner using the
services documented in [`docs/services.md`](docs/services.md).

## Requirements

- PHP 8.3+ with the usual Laravel extensions
- Composer 2
- Node 20+ and npm (only for the Vite assets)
- MySQL 8 (the working `.env`) or SQLite (the default `.env.example` and tests)

## Setup

### Fresh checkout

```bash
composer setup
```

`composer setup` installs PHP and npm dependencies, copies `.env.example` to
`.env` when missing, generates the application key, runs `php artisan migrate
--force`, and builds the assets.

Then create the public storage link (required before uploaded catalog images
can be served):

```bash
php artisan storage:link
```

### Environment

Copy `.env.example` to `.env` if it does not exist and set the database
connection. The admin seeder never creates a default password; set these before
seeding:

```dotenv
ADMIN_NAME="Administrator"
ADMIN_EMAIL=you@example.com
ADMIN_PASSWORD=a-strong-password
```

`ADMIN_EMAIL` and `ADMIN_PASSWORD` are required by `AdminUserSeeder`. Leave
`ADMIN_PASSWORD` empty in files you commit.

The panel is served at `/admin`. Configure the admin panel middleware and
branding in `app/Providers/Filament/AdminPanelProvider.php`.

### Database

Run additive migrations only:

```bash
php artisan migrate
```

The local MySQL database contains real data. Do **not** run `migrate:fresh`,
`migrate:refresh`, `migrate:reset` or `db:wipe`; every migration in this
repository is additive and has a working `down()`.

### Seeders

`php artisan db:seed` calls, in order:

1. `StoreSettingsSeeder` — the single settings row and the USD→NPR rate
2. `CatalogSeeder` — categories, collections and products from
   `database/seeders/data/catalog.json`
3. `ContentSeeder` — store content, team members and production partners from
   `database/seeders/data/content.json`, copying bundled images to the `public`
   disk
4. `AdminUserSeeder` — the first staff account from `ADMIN_*`

Seed one class at a time when needed:

```bash
php artisan db:seed --class=StoreSettingsSeeder
php artisan db:seed --class=CatalogSeeder
php artisan db:seed --class=ContentSeeder
php artisan db:seed --class=AdminUserSeeder
```

All seeders are idempotent (`updateOrCreate`) and skip no data. The optional
`DemoOrdersSeeder` creates realistic local demo orders and is guarded by
`app()->environment('local')`; it is never called by `DatabaseSeeder`:

```bash
php artisan db:seed --class=DemoOrdersSeeder
```

## Development

```bash
composer dev
```

This starts the PHP web server on <http://localhost:8000>, the database queue
worker, and Vite in one command. Sign in at <http://localhost:8000/admin>.

Useful commands:

```bash
php artisan migrate              # apply new additive migrations
vendor/bin/pint                  # format PHP
vendor/bin/pint --test           # check formatting only
npm run build                    # rebuild CSS/JS assets
```

## Testing

```bash
composer test
```

`composer test` clears the config cache and runs PHPUnit 12. Tests use an
in-memory SQLite database configured in `phpunit.xml`; they never touch the
working MySQL database. Run one test file or filter with:

```bash
php artisan test tests/Feature/DashboardTest.php
php artisan test --filter=test_revenue_chart_toggles_currency
```

Feature tests drive Filament with `Livewire::test(Page::class)` after selecting
the admin panel:

```php
Filament::setCurrentPanel(Filament::getPanel('admin'));
```

Tables use deferred loading, so tests that assert table rows call
`->loadTable()` after applying filters.

## What is in the panel

- **Catalog** — products (dual USD/NPR prices, images, colours, sizes,
  specifications, Etsy reference, reorderable table), categories, collections.
- **Sales** — orders (view-only, status transitions, mark paid, cancel and
  restock), customers, coupons, shipping zones with nested methods.
- **Inventory** — stock table with add/remove/set adjustment and a recent
  movement log.
- **Content** — reviews, team members, production partners, newsletter
  subscribers with CSV export.
- **Administration** — staff users and the tabbed store settings page.
- **Dashboard** — revenue/orders/low-stock/customer stats, a 30-day revenue
  chart with a USD/NPR toggle, recent orders and best-selling products.

## Documentation

- [`docs/KRISAL-HANDICRAFT-admin-panel-guide.docx`](docs/KRISAL-HANDICRAFT-admin-panel-guide.docx) — printable Word handbook for staff and maintainers
- [`docs/currency.md`](docs/currency.md) — USD/NPR rules and the effective NPR
  override fallback
- [`docs/decisions.md`](docs/decisions.md) — every implementation decision, one
  line each
- [`docs/schema.md`](docs/schema.md) — tables, columns and a Mermaid ER diagram
- [`docs/services.md`](docs/services.md) — how the future API should call
  `CurrencyConverter`, `StockService`, `OrderReferenceGenerator` and
  `Coupon::discountFor`, including an order-placement example
- [`docs/production-optimization.md`](docs/production-optimization.md) — build
  and cache notes
