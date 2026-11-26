# Implementation report

Phases 0–5 are complete. Final automated verification: `php artisan migrate`
(nothing pending), `vendor/bin/pint` (clean), `composer test` — **90 tests, 529
assertions, all passing**.

## Phase 0 — review fixes and currency hardening

Files changed:

- `AGENTS.md`, `bootstrap/providers.php`
- `app/Services/CurrencyConverter.php`
- `app/Providers/AppServiceProvider.php`
- `app/Filament/Support/MoneyFields.php`
- `app/Rules/CompareAtPriceNprRule.php` (new)
- `app/Filament/Resources/Products/ProductResource.php`
- `app/Filament/Resources/Products/Schemas/ProductForm.php`
- `app/Filament/Resources/Products/Tables/ProductsTable.php`
- `app/Filament/Resources/Products/Actions/DuplicateProductAction.php`
- `app/Filament/Pages/StoreSettings.php`
- `database/seeders/DatabaseSeeder.php`
- `tests/Feature/AdminCatalogCrudTest.php`, `CurrencyTest.php`,
  `ProductAdminTest.php`

Migrations: none.

Tests: currency singleton/cache behaviour, implicit NPR compare-at validation,
whole-rupee NPR inputs, slug autofill, duplicate-products reset, bulk action
notifications, rate-change confirmation and logging.

## Phase 1 — store content (CMS)

Files changed:

- `app/Models/StoreSetting.php`, `TeamMember.php`, `ProductionPartner.php`
- `app/Filament/Pages/StoreSettings.php` plus its Blade view
- `app/Filament/Resources/TeamMembers/*`,
  `app/Filament/Resources/ProductionPartners/*`
- `database/seeders/ContentSeeder.php`, `DatabaseSeeder.php`,
  `database/seeders/data/content.json`, seeded images
- `tests/Feature/ContentTest.php`

Migrations added:

- `2026_11_24_000001_extend_store_settings_for_content.php`
- `2026_11_24_000002_create_team_members_table.php`
- `2026_11_24_000003_create_production_partners_table.php`

Tests: settings tabs save, team/partner CRUD, reorder, idempotent content
seeding.

## Phase 2 — shipping, coupons, reviews, newsletter

Files changed:

- Enums `CouponType`, `ReviewSource`, `ReviewStatus`, `SubscriberSource`,
  `SubscriberStatus`
- Models `ShippingZone`, `ShippingMethod`, `Coupon`, `Review`,
  `NewsletterSubscriber`; `Product` reviews relation
- Filament resources for `ShippingZones`, `Coupons`, `Reviews`,
  `NewsletterSubscribers` (schemas, tables and pages)
- Factories for all five entities
- `config/countries.php` (full ISO-3166 alpha-2 map)
- `database/seeders/ContentSeeder.php`
- `docs/decisions.md`
- `tests/Feature/ShippingAndMarketingTest.php`

Migrations added:

- `2026_11_24_000004_create_shipping_zones_table.php`
- `2026_11_24_000005_create_shipping_methods_table.php`
- `2026_11_24_000006_create_coupons_table.php`
- `2026_11_24_000007_create_reviews_table.php`
- `2026_11_24_000008_create_newsletter_subscribers_table.php`
- `2026_11_24_000009_align_coupon_columns.php`

Tests: zone/method validation and dual currency, coupon validity and
`discountFor()`, review approvals not touching product ratings, newsletter
lowercase emails and unsubscribe/resubscribe, seeded counts (4 coupons, 1
zone/2 methods, 10 reviews).

## Phase 3 — customers, orders, payments, inventory

Files changed:

- Enums `OrderStatus`, `PaymentStatus`, `PaymentProvider`,
  `StockMovementReason`
- Models `Customer`, `Order`, `OrderItem`, `Payment`, `OrderCounter`,
  `StockMovement`
- `app/Services/OrderReferenceGenerator.php`, `StockService.php`
- `app/Exceptions/InsufficientStockException.php`
- `app/Observers/ProductObserver.php`, registered in `AppServiceProvider`
- `app/Filament/Resources/Orders/*` (list/view only),
  `app/Filament/Resources/Customers/*`
- `app/Filament/Pages/Inventory.php` plus its Blade view
- `app/Filament/Widgets/RecentStockMovements.php`
- Factories for customers, orders, order items, payments, stock movements
- `database/seeders/DemoOrdersSeeder.php`
- `tests/Feature/CommerceTest.php`

Migrations added:

- `2026_11_25_000001_create_customers_table.php`
- `2026_11_25_000002_create_order_counters_table.php`
- `2026_11_25_000003_create_orders_table.php`
- `2026_11_25_000004_create_order_items_table.php`
- `2026_11_25_000005_create_payments_table.php`
- `2026_11_25_000006_create_stock_movements_table.php`

Tests: reference uniqueness and year rollover, stock never negative, movement
logging, cancel-and-restock exactly once, enforced status transitions, inline
stock edits creating manual movements, lifetime spend aggregation.

## Phase 4 — dashboard and professional polish

Files changed:

- `app/Providers/Filament/AdminPanelProvider.php` (brand, logo, collapsible
  sidebar, breadcrumbs, unsaved alerts, global search, navigation groups)
- Widgets `StoreStatsOverview`, `RevenueChart`, `RecentOrders`,
  `BestSellingProducts` (new); `LowStockProducts` sort updated;
  `CatalogStatsOverview` removed
- `app/Filament/Support/TableDefaults.php` (new)
- Tables updated for every resource plus Inventory
- Forms restructured for Categories, Collections, Products, Users, Customers,
  plus existing compliant forms
- `app/Models/Product.php` order-items relation
- `app/Providers/AppServiceProvider.php` sticky form actions
- `docs/decisions.md`
- `tests/Feature/DashboardTest.php`
- `tests/Feature/ProductAdminTest.php` (deferred-table loading)

Migrations: none.

Tests: dashboard and list/view pages render with data under
`preventLazyLoading`, the five stats render, revenue chart excludes cancelled
orders and toggles USD/NPR, best-selling excludes cancelled orders, recent
orders shows only the latest five.

## Phase 5 — documentation and handoff

Files changed:

- `docs/schema.md` (new)
- `docs/services.md` (new)
- `docs/final-report.md` (new)
- `README.md` (replaced the Laravel placeholder with project setup, seeding,
  testing and panel overview)

Migrations: none.

## Deviations and notes

- Roles and permissions remain out of scope by the pre-decided plan; every
  active staff user can open every resource.
- `max_uses_per_email` is stored and editable but not enforced; order placement
  is owned by the future manual API.
- Review reordering applies to the whole review table via `sort_order`; it is
  only meaningful on the storefront for featured reviews.
- Shipping method prices and coupon values follow the same USD + optional NPR
  override rule as products.
- The existing `store_settings.usd_to_npr_rate` column has a database default of
  `135` from the original schema; application code never uses a hardcoded rate
  and always reads it through `CurrencyConverter`.
- The panel intentionally has no custom Vite theme; only
  `resources/css/app.css` and `resources/js/app.js` are Vite inputs.
- `DemoOrdersSeeder` is local-only and deliberately not part of
  `DatabaseSeeder`.
- No API routes, controllers, API resources, tokens, storefront or React code
  were added.
- No raw card data or CVV is stored; payment payloads are limited to
  non-sensitive gateway metadata.
- All migrations are additive with working `down()`. Nothing destructive
  (`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`) was run on the
  working database.

## Manual browser checklist

Log in at `/admin` with the `ADMIN_EMAIL` / `ADMIN_PASSWORD` account, then:

1. **Branding** — confirm the sidebar shows “KRISAL HANDICRAFT”, the logo from
   Store settings when one is uploaded, the collapsible sidebar, breadcrumbs and
   the catalog/sales/inventory/content/administration groups in order.
2. **Product with NPR override and images** — create a product:
   - USD price 100, NPR override 14000, compare-at USD 120, leave compare-at NPR
     blank (must save);
   - upload two images, add a colour, a size and two specifications;
   - save, reopen, drag the images to reorder, save again and confirm the new
     order persists in the catalog table.
3. **Rate change** — change the USD→NPR rate in Store settings by more than 20%;
   confirm the change needs the confirmation checkbox and that a log entry is
   written. Reopen a product with no NPR override and confirm the effective NPR
   follows the new rate.
4. **Coupon** — create a percentage coupon and a fixed coupon; switch the type
   and confirm only the relevant value fields remain visible. Check the validity
   badge for scheduled, expired and disabled states.
5. **Cancel an order and restock** — open an order, note an item’s stock, use
   “Cancel & restock”, confirm the modal, then verify the stock increased exactly
   once and the order status is `cancelled`. Repeat the action and confirm it is
   refused.
6. **Status transitions** — on a pending order confirm only processing and
   cancelled are offered; advance through processing and shipped, then confirm
   delivered is final. Mark a payment paid and check the payment status badge.
7. **Reorder a table** — drag rows in Categories, Collections, Team members,
   Production partners or Shipping zones and confirm the new order survives a
   refresh.
8. **Table polish** — check search placeholders, the collapsible filter panel,
   deferred row loading, pagination options 10/25/50 with 25 default, striped
   rows, row links and empty states on every list page.
9. **Inventory** — adjust stock with add/remove/set plus a reason note and
   confirm a new movement appears in the recent movements list.
10. **Newsletter** — unsubscribe and resubscribe a subscriber, then use “Export
    CSV” and confirm the downloaded file streams the rows.
11. **Dashboard** — confirm the five stats, the 30-day revenue chart, the USD/NPR
    toggle (cancelled orders excluded), recent orders and best-selling products
    all render without errors.
12. **Forms** — confirm the two-column layout with sidebar cards, sticky save
    actions, helper text, placeholders and icons on every resource form.
