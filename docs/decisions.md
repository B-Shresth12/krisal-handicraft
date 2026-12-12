# Decisions

One line per decision, in roughly the order they were made.

## Scope and conventions

- Roles/permissions are out of scope for this stage; every active staff user can access every resource.
- No public API, storefront, React code, or auth tokens are built in this repository.
- Every amount is entered twice by the admin: USD in `<field>` and whole rupees in `<field>_npr`. Nothing is converted and there is no exchange-rate setting. `products.price_npr` is required (NOT NULL, form says "Please enter the price in NPR."); optional pairs (compare-at, coupon minimum, fixed coupon value) are all-or-nothing. (Changed 2026-12-08: previously NPR was an optional override of USD x a store rate; the migration `remove_currency_conversion` filled blank NPR amounts once at the last rate and dropped `store_settings.usd_to_npr_rate`.)
- The API sends each amount only in the visitor's currency (`App\Support\ClientCurrency`: NPR when the client country is `NP`, else USD; one lookup per request). Responses never contain the other region's price or the compare-at price. `OrderPricingService::quote()` still computes both currencies (orders store both); `present()` strips the response to one. The coupon minimum and wording follow the visitor's currency. Orders are shown in their own `display_currency`, which is the visitor's currency at checkout (not sent by the client). Product responses are server-cached per currency and carry `Vary: CF-IPCountry`, or `private` when the country came from GeoIP.
- Migrations are additive and every `down()` reverses its `up()`; `migrate:fresh/refresh/reset` and `db:wipe` are never run.
- `symfony/intl` is not installed, so the ISO 3166-1 alpha-2 list lives in `config/countries.php`.
- Models use PHP attributes (`#[Fillable]`); resources keep `Schemas/` and `Tables/` classes per entity.
- Brand name is required on the store settings form because it also feeds the panel brand.
- `about_story_paragraphs` is stored as a flat JSON array of strings; the simple repeater flattens items on dehydrate.

## Catalog and content

- Product rating and review count stay stored values; approving or rejecting a review never recomputes them.
- `ContentSeeder` copies bundled images into the `branding/` directory of the public disk and is idempotent via `updateOrCreate`.
- Seeder order is `StoreSettingsSeeder`, `CatalogSeeder`, `ContentSeeder`, then `AdminUserSeeder` last.
- Team members and production partners use drag reordering on `sort_order` with no visible sort field.

## Shipping

- A single active worldwide zone acts as the checkout fallback; the form validates that no second active worldwide zone exists.
- The worldwide rule is attached to both `is_worldwide` and `is_active`, because either toggle can create a conflict.
- Shipping methods are edited inside the zone form through a relationship repeater ordered by `sort_order`.
- Shipping method codes are unique per zone (database unique index plus repeater `distinct()`).
- Delivery estimates are free-text strings so courier wording stays exactly as the store advertises it.

## Coupons

- Coupon codes are stored uppercase and compared case-insensitively.
- `percent` coupons use `value` as a 1-100 percentage and have no NPR field.
- `fixed` coupons store USD in `value` and whole rupees in `value_npr` (required for fixed coupons).
- Coupon columns were aligned to the shared vocabulary (`min_subtotal`, `max_uses`, `max_uses_per_email`) with a guarded additive migration rather than editing an already-applied migration.
- `isCurrentlyValid()` checks only active/schedule/usage; the cart subtotal is checked separately with `meetsMinimum()`.
- `discountFor()` returns a two-decimal string and never discounts more than the subtotal.
- Validity badges use the states active, scheduled, expired, exhausted, and disabled.
- `max_uses_per_email` is stored for the future API but is not enforced in the admin because there is no redemption log yet.

## Reviews and newsletter

- Review source is an `imported|storefront` enum; source is nullable for imported legacy rows without a source.
- Review table reordering applies to `sort_order` for the storefront's featured list; it is only meaningful for featured reviews.
- Bulk and row Approve/Reject actions update only the review row, never the product rating or review count.
- Newsletter source is a `home|footer|admin` enum.
- Newsletter emails are always lowercased and trimmed by a model mutator so lookups are predictable.
- Newsletter CSV export is a streamed download in the list page header, not a Filament Exporter.

## Customers and orders

- Customers have no password; guest buyers become customer rows keyed by a lowercased email.
- Order references come from a per-year `order_counters` row locked with `lockForUpdate` inside a transaction and formatted `KRISAL-YYYY-#####`.
- Order amounts are immutable snapshots stored in both currencies (`orders.exchange_rate` is only kept for orders placed before 2026-12-08); the admin never recalculates totals.
- Staff may set any order status from any other (2026-12-13, owner decision; replaces the earlier one-way transitions). Cancelling restocks the items; reopening a cancelled order takes them out again and is refused when stock is short. Customer self-service cancellation is still limited to pending orders.
- The order resource has no create or edit page because orders are created by the future manual API, not by staff.
- Marking a payment paid updates the latest payment row or creates one for the order total.
- Cancel & restock is a shortcut for setting the status to cancelled: it locks the order and restores each item once with an `order_cancelled` movement.
- Customer lifetime spend is the sum of `total_usd` over non-cancelled orders, eager-loaded with `withSum` to avoid N+1 queries.
- Payments store only non-sensitive gateway response payloads; no card number or CVV is ever stored.
- `StockService` writes exactly one movement per call and suppresses the product observer to avoid duplicate rows.
- Decrements below zero throw `InsufficientStockException` and leave both stock and the movements table untouched.
- Manual inline stock edits in the product table are logged as `manual` movements by the product observer.
- Inventory is a custom Filament page with an add/remove/set adjust action plus a reason note.
- `RecentStockMovements` is a non-discovered table widget embedded in the inventory page and refreshed on adjustment.
- The order navigation badge counts pending orders without caching.
- `DemoOrdersSeeder` is local-only, guarded by `app()->environment('local')`, and never called by `DatabaseSeeder`.

## Dashboard and panel polish

- Dashboard revenue means the sum of `total_usd`/`total_npr` over orders whose status is not `cancelled`.
- The 30-day revenue chart groups by `DATE(placed_at)` so the SQL works on both MySQL and the SQLite test database.
- Best-selling products are the top five products by summed `order_items.quantity`, excluding items whose order is cancelled.
- Recent orders and best-selling products use `TableWidget` with `paginated(false)` and explicit eager loads / `withSum` aggregation.
- Navigation groups are ordered Catalog, Sales, Inventory, Content, Administration via `Panel::navigationGroups()` with Heroicon group icons.
- The panel brand logo is read straight from `StoreSetting::query()->value('logo_path')` so rendering never creates a settings row.
- Sticky form actions are enabled globally with `BasePage::$formActionsAreSticky = true` in `AppServiceProvider::boot()`; Filament traits cannot redeclare the parent property per page.
- Table polish is centralised in `App\Filament\Support\TableDefaults::apply()`: deferred loading, 10/25/50 pagination (25 default), search placeholder, collapsible filters above content, striped rows and an empty state with a create action.
- Tests that assert table rows call Livewire's `loadTable()` because `deferLoading()` keeps rows out of the initial render.

## Public storefront API (/api/v1)

- Routes live in `routes/api.php` with `apiPrefix: 'api/v1'`; the admin panel and the API share the app but not the middleware.
- One envelope helper (`App\Support\ApiResponse`) appends `"source": "LARAVEL_API"` to every success body; errors use the same helper so the contract cannot drift.
- `App\Support\ApiErrorRenderer` is the only exception renderer for `/api/*`; it maps validation to 422, model/route misses to 404, HTTP exceptions to their status (429 message fixed), and everything else to a generic 500 with no trace or SQL, even in local.
- CORS is published as `config/cors.php`: paths `api/*`, GET/POST/OPTIONS, origins from `FRONTEND_URLS`, headers include `Idempotency-Key`, credentials disabled. `php-cors` lowercases the header names in the response, which is valid HTTP.
- Named limiters: `api` 120/min (attached to every route through `throttleApi('api')`), `checkout` 10/min, `newsletter` 5/min, `order-lookup` 20/min, all keyed by IP.
- Catalog filtering/sorting/related logic lives in `App\Services\ProductCatalogService`; controllers only translate HTTP to service calls.
- `limit` defaults to 100 on `/products` and to 4 on the subset endpoints; it is clamped to 1-100 rather than validated, because the frontend treats it as a preference.
- `ids` filtering preserves the requested order in PHP after a single query, and the response `total` is the number of matches before `limit`.
- A single `App\Http\Resources\Api\ProductResource` is used everywhere; it sets `$wrap = null` so the storefront receives the object directly.
- Empty `specifications` are cast to `(object) []` so the JSON is `{}`, never `[]`.
- Image URLs come from `Storage::disk('public')->url()`, which is built on `APP_URL` by `config/filesystems.php`.
- `orders` gained a nullable unique `idempotency_key` (100 chars) and a `shipping_method_snapshot` JSON column so a retried checkout and an old receipt stay correct; the migration is additive with a real `down()`.

## Storefront content, shipping and newsletter

- The category list always starts with the pseudo-category `{id: "all", name: "All Offerings", slug: "all"}`; `/categories/all` returns the same object instead of a 404.
- A category `description` is omitted when blank, as the contract allows; collection `description` is always present and `""` when blank.
- Collection `itemCount` is a `withCount` of active products (soft-deleted products excluded by the relation scope); the fallback image is a correlated subquery over the collection's first active product image, so listing collections stays two queries.
- Reviews are approved-only, ordered by `sort_order`, `limit` defaults to 100 and is clamped to 1-100; `date` uses `d M, Y` and `productTitle` falls back to the linked product name.
- Shipping zones are loaded in PHP (there are few) instead of JSON SQL, so `whereJsonContains` portability is not a concern. Country names match `config/countries.php` case-insensitively; unknown names are a 422 on `country`.
- Shipping method objects omit `freeThreshold` / `freeThresholdNpr` when the method has no threshold; all other keys are always present.
- The worldwide zone is the bootstrap shipping list; country-specific zones are only exposed through `/shipping/methods`.
- Payment options live in `App\Enums\PaymentMethod` (`cod|fonepay|card`) with `provider()` mapping `card` to `stripe`; the checkout will reuse it.
- `/bootstrap` is cached for 60 seconds under `api.bootstrap.{version}.{country}`; `StorefrontCacheObserver` bumps `api.bootstrap.version` on saved/deleted of StoreSetting, TeamMember, ProductionPartner, ShippingZone and ShippingMethod.
- The visitor country comes from `CF-IPCountry` when that header is sent: upper-cased, must be a 2-letter code present in `config/countries.php`; `XX`, blank and anything else is `null`. Without the header (hosting may not be behind Cloudflare) `ClientCountry` looks the client IP up at `shop.geoip.url` (cached per IP: a day, failures 10 minutes); private/loopback IPs use `shop.geoip.local_country`. Any failure is `null`, so the suggestion is USD. Such `/bootstrap` responses are `Cache-Control: private` because they vary by IP. (Changed 2026-12-08: previously CF-IPCountry only, no third-party lookup.)
- Newsletter subscribe is idempotent: 201 when the row is created, 200 when it already exists (including re-subscribing an unsubscribed address), same body both times.

## Cart quote and checkout

- `OrderPricingService::quote()` is the only place amounts are computed; `PlaceOrderService` calls it inside the transaction after locking products, so the quote page and the persisted order cannot disagree. Client totals, prices and card fields are never read (the Form Request only validates known keys and the service uses `validated()`).
- Option checks are case-insensitive. When a product has colours/sizes, an empty value is `invalid_color`/`invalid_size`; when it has none, any value (normally `""`) is accepted.
- A zero-stock line is `out_of_stock` (`available: 0`); `insufficient_stock` is reserved for `quantity > stock_quantity > 0`. Both map to the 409 code `insufficient_stock`; colour/size issues map to `invalid_option`. The 409 `code` is taken from the first issue.
- `shippingMethod.freeThreshold` is omitted when the method has none, consistent with the shipping endpoints.
- Coupon labels: percent `CODE (10% Off)`, fixed `CODE ($50.00 Off)`. The minimum-subtotal error names the USD minimum.
- Checkout re-reads the coupon with `lockForUpdate`, re-checks validity (incl. `max_uses`) and increments `used_count` in the same transaction; an invalid coupon at checkout is a 422 on `couponCode` (the quote returns 200 with `couponError`). `max_uses_per_email` is not enforced yet.
- Idempotency: the key is looked up before and (on a unique-constraint race) after the transaction; a replay returns 200 with the original receipt. The key is not bound to the request body.
- `ApiConflictException` exposes its code as `conflictCode` because PHP forbids redeclaring `Exception::$code` as readonly.
- Receipt items are rebuilt from order snapshots; `product` is the live product (soft-deleted included) or a minimal snapshot-based product object if the row is gone.
- Order lookup returns the identical 404 body for an unknown reference, missing email or wrong email.

## Customer accounts (Part 2, Stage A)

- `laravel/sanctum` ^4.5 is the only new package; installed by `vendor:publish`, not `install:api`. `Customer` extends `Illuminate\Foundation\Auth\User` and uses `HasApiTokens`/`Notifiable`; staff `User` is untouched.
- Guard `customer` (driver `sanctum`, provider `customers`). Sanctum's `Guard::hasValidProvider` rejects tokens whose owner is not a `Customer`. `sanctum.guard` is `[]` so the staff session is never accepted as a customer; `Customer` does not implement `FilamentUser`, so it can never open `/admin`.
- Tokens: name `storefront`, ability `customer`, `expires_at` = now + `SANCTUM_EXPIRATION` minutes (default 43200). Abilities are not checked per route yet: every customer token has the single ability.
- Password resets use a separate `customer_password_reset_tokens` table because staff and shoppers may share an email. The reset link is built by `App\Notifications\CustomerResetPassword` (scoped to customers) instead of the global `ResetPassword::createUrlUsing`, which would also change staff links.
- Verification codes are stored as `hash_hmac('sha256', code, APP_KEY)` and compared with `hash_equals`. Sending a new code deletes old ones. Wrong attempts increment a counter under a row lock; after 5 the code is dead.
- `send-code` is throttled 3/min per customer (limiter `email-code`). Login throttle key is lowercase email + IP.
- Registering with a guest-checkout email claims that row (orders included) but the email stays unverified; order history (Stage C) requires verification, so claiming alone does not expose past orders.
- `customer.country` is the stored ISO-2 code (`""` when null); profile/register accept a name or code. Address `country` is stored as typed (like checkout addresses).
- Address limit (10) is a 422 on `address`. Deleting the default promotes the oldest remaining address. `findOrFail` on the customer's relation makes other customers' ids a plain 404.
- `forgot-password` and `email/verify` validate their single field inline with `$request->validate()` rather than a dedicated Form Request.

## Server cart and wishlist (Part 2, Stage B)

- `App\Support\Requester` resolves the owner: a valid Bearer customer wins, else `X-Guest-Token` (UUID v4, case-insensitive, stored lower-case). An invalid Bearer token is treated as absent (falls back to the guest token). A malformed guest token is a 422 on `X-Guest-Token`; none at all is 422 `guest_token_required`.
- Carts store product/option/quantity only and are priced on every response by `OrderPricingService::quote()`, so the cart body is the quote body plus `itemCount` (sum of quantities) and `deliveryMethod` (the stored code).
- Add: quantities add up, capped at 99; option problems are 422 on `color`/`size`; stock is checked on the resulting quantity (409 `insufficient_stock`/`out_of_stock`, message from the issue). PATCH re-checks stock only when the quantity grows. Unknown `lineId` is 404 "Cart item not found.".
- Import and merge skip stock/option checks (they cap at 99); problems surface in `issues` like the quote.
- `PUT /cart/coupon` validates against the current cart via the quote; the stored code is the canonical coupon code. `PUT /cart/shipping` checks the method exists in the zone for `country` (worldwide when absent).
- `last_activity_at` is touched on every cart access; `carts:prune` (daily) deletes guest carts idle > 30 days (falling back to `updated_at` when `last_activity_at` is null). Customer carts are never pruned.
- Wishlist order is insertion order (`id`); inserts use `insertOrIgnore` so concurrent duplicate adds are harmless. `ids` and `count` only include active products.
- `POST /orders`: when `items` is empty/absent, the requester's cart supplies items, coupon (unless `couponCode` is present in the body) and delivery method (unless sent). The cart is cleared in the order transaction only when it was used. With a Bearer token the order's `customer_id` is the signed-in customer and the email-matched guest upsert is skipped; guest lookup (`GET /orders/{ref}?email=`) then matches the account email.
- `ApiErrorRenderer` now lets `HttpResponseException` through, so services can throw contract-specific bodies (e.g. 404 "Product not found.") instead of being turned into a 500.
- Feature tests that send several Bearer/guest requests use `FreshAuthPerRequest` because the test app keeps the resolved guard user between requests.

## Order history, cancellation, reviews (Part 2, Stage C)

- `/me/orders*` and review submission require `auth:customer` plus `EnsureCustomerEmailVerified` (403 `email_unverified`; the review variant says "Please verify your email to write a review.").
- History is newest first by `placed_at`, then id; `itemCount` is the sum of item quantities; `total`/`totalNpr` are the order snapshots.
- **Cancellation rule:** a customer may cancel only while `status = pending` AND `payment_status = pending`. In one transaction (order and products locked, products in id order): status → cancelled, every item restocked through `StockService::increment` (reason `order_cancelled`), the coupon's `used_count` decremented (never below 0), pending payments → `failed` with `failure_reason = "order cancelled"`. `OrderCancelled` is dispatched after commit. A second cancel is the 409 `order_not_cancellable` (stock untouched).
- The 409 renderer omits `issues` when there are none (order conflicts have no line issues).
- `StockService`/`ProductObserver` now take the acting user from the `web` guard explicitly: under `auth:customer` the default guard is the customer guard, and a customer id must never land in `stock_movements.user_id` (FK to staff users).
- Reviews: `reviews.customer_id` (nullable FK) with UNIQUE(customer_id, product_id). Submissions are `pending`, source `storefront`, `reviewed_at` = today, author = first name + last initial ("Bijay S."; a single name is kept). The comment is `strip_tags` + trimmed before the 10–1000 validation. Duplicate / purchase-gate failures are 422 on `review`.
- Product review listing is newest first (`reviewed_at`, id) with `perPage` 1–50; `summary.average` is rounded to one decimal, `distribution` always has keys "5".."1". `products.rating`/`review_count` are never touched.

## Misc endpoints and scope (Part 2, Stage E)

- Stage D (payments: gateway providers, payment endpoints, webhook table, bootstrap `currency` per payment method) was dropped at the owner's request. `/bootstrap` `paymentMethods` keeps the Part 1 shape (`cod|fonepay|card`), and orders stay `payment_status = pending` until staff update them. Payment columns added so far: `payments.failure_reason` only.
- `/currency` reuses `StorefrontBootstrapService::currency()`, the same code that builds the bootstrap `currency` block (not cached; it is cheap).
- `/health` is liveness only (no DB ping), so it never leaks infrastructure details.
- Newsletter unsubscribe: `token = hash_hmac(sha256, lowercase email, APP_KEY)` via `NewsletterSubscriber::unsubscribeToken()`, compared with `hash_equals`; the response is identical whether or not the email exists or the token matches. It shares the `newsletter` limiter (5/min).

## Query efficiency (Stage F, Parts 1-2)

- Indexes: one additive migration (`2026_12_03_000001`), all names end in `_idx`; map in `docs/indexes.md`. Composite indexes never lead with an FK column, because MySQL would silently drop the implicit FK index (seen on `orders.customer_id`); `down()` recreates the FK index first so a rollback restores the exact original set. Redundant single-column indexes are listed, not dropped.
- Product lists: one product query plus six constrained eager loads selecting only the columns `ProductResource` reads. `related` is one `UNION ALL` (same category first, then the rest). `bestsellers`/`newArrivals` are one query ordered by the flag (fallback to all products is decided from the first row). `related` and review endpoints look the product up without relations (`findLight`).
- `GET /products`: `page`/`perPage` (max 100) are optional and add a `meta` block (same shape as `/products/{id}/reviews`); without them `limit` applies with its documented default of 100, and `shop.max_products_per_request` (default 1000, env `SHOP_MAX_PRODUCTS_PER_REQUEST`) is an extra upper bound (so the existing contract is unchanged). `total` is always the full match count.
- Checkout and cancellation write stock with `StockService::adjustMany`: one guarded `UPDATE ... SET stock_quantity = stock_quantity + CASE id ... WHERE ... AND stock_quantity + CASE ... >= 0` and one bulk `INSERT` of movements; order items are one bulk `INSERT`. Products are still row-locked first, so `quantity_after` is exact; the WHERE guard is a second line of defence and any refusal renders as a 409 `insufficient_stock`.
- Fixed while here: checkout now checks the summed quantity of all lines of one product against its stock (two colours of one product could previously oversell and 500).
- Coupons are matched with `code = UPPER(input)` (the admin form stores upper-case codes) so `coupons_code_unique` is used; coupon usage is still incremented under the row lock taken in checkout.
- Cart merge/import: one locked read plus one `upsert` on the existing unique key; wishlist adds are one multi-row `insertOrIgnore`. Cart reads touch `last_activity_at` at most hourly (it only feeds the 30-day prune).
- `Model::shouldBeStrict()` (lazy loading, missing attributes, silently discarded attributes) is on outside production; the whole suite passes with it.
- Slow queries: `DB::listen` logs any query >= `DB_SLOW_QUERY_MS` (default 500, 0 disables) as a warning with SQL but no bindings, so no personal data reaches the log.

## Catalog cache and HTTP caching (Stage F, Part 3)

- `App\Support\CatalogCache`: keys `catalog:{version}:{endpoint}:{md5 of normalized params}`; the version lives in `catalog:version` (created with `Cache::add`, bumped with `Cache::increment`). Values are `{status, json, etag}`, so a warm hit decodes nothing and runs no SQL; 404 bodies are cached too (they follow the same version). `Cache::flexible` with `[600, 900]`: fresh 10 minutes, then up to 5 minutes stale while one request refreshes after the response. Searches longer than 64 characters bypass the cache.
- Correctness over hit rate: one version for the whole catalog, bumped on any change, rather than per-endpoint tags. Admin edits are rare; a full miss costs a handful of indexed queries.
- Bumps run in `DB::afterCommit`, so a concurrent request cannot rebuild an entry from pre-commit data under the new version, and a rolled-back transaction bumps nothing.
- Invalidation sources: `StorefrontCacheObserver` (saved/deleted/restored/forceDeleted) on Product, its four child models, Category, Collection, the new `CollectionProduct` pivot model (attach/detach/sync now fire events), Review, StoreSetting, TeamMember, ProductionPartner, ShippingZone, ShippingMethod; explicit bumps in `StockService::adjustMany` (checkout, cancellation) and in `afterReordering` on the five reorderable Filament tables.
- `/bootstrap`: the store/shipping/payment part is cached once (not per country); the `currency` block is composed per request, then the ETag is computed over the final body.
- HTTP: `ApiCacheHeaders` (appended to the `api` group) gives ETag'd 200s `Cache-Control: public, max-age=0, must-revalidate, s-maxage=60` and answers a matching `If-None-Match` with an empty 304. Every other response gets `no-store, private` and `Vary: Authorization, X-Guest-Token`. `/bootstrap` and `/shipping/methods` also send `Vary: CF-IPCountry`. Browsers revalidate on every request; only a CDN may hold a response for up to a minute. The server cache itself is never stale. (Changed 2026-12-02: the earlier `max-age=60, stale-while-revalidate=300` let browsers show stale catalog data for up to six minutes after an admin edit.)
- CORS preflights are cached for a day (`max_age` 86400).

## Perf tooling, EXPLAIN fixes, FULLTEXT (Stage F, Part 4)

- `perf:seed-catalog`, `perf:purge`, `perf:explain`, `perf:benchmark` refuse to run unless `APP_ENV=local` and the database name ends in `_perf` (`GuardsPerfDatabase`). Synthetic identifiers are `perf-` prefixed (products, slugs, reviews `source_ref`, customer emails, the shipping zone) or `PERF-` (order references), so `perf:purge` removes exactly them. The seeder is deterministic (`mt_srand(42)`) and runs `ANALYZE TABLE` afterwards so plans match long-lived tables. The benchmark drives the real HTTP kernel (full middleware), with a distinct client IP per request so the rate limiters don't distort the numbers, and writes `docs/performance-report.md`.
- EXPLAIN fixes from the 5,000-product run: child eager loads are ordered `(product_id, sort_order, id)` (same per-product order, but index-ordered, so no filesort); the natural product order uses `FORCE INDEX (products_active_sort_idx)` because MySQL otherwise picked another `(is_active, deleted_at, ...)` composite, or with `USE INDEX` a full scan, and filesorted (3-4x slower on deep pages and the 1000-row list). The hint is applied only to the natural order without price/rating range filters, where it is always the right index.
- Accepted, documented costs: the collection fallback image (first image of an active product, ordered by image sort) is a correlated subquery whose cost grows with the products in active collections (~130 ms cold at 5,000 products; an extra index did not help), cached for 10 minutes. Collections with an `image_path` don't need it. A 1000-row list (an earlier draft of the cap) cost ~0.7 s cold, mostly serialization; the default 100-row list is far cheaper, and the storefront should page with `page`/`perPage`.
- FULLTEXT: not added. `search` keeps `LIKE '%term%'` over name, descriptions and category name, because FULLTEXT changes the results (word tokens, minimum word length, stopwords, no infix matches), which would change the API contract. Measured ~125 ms cold at 5,000 products, and cached afterwards. Revisit with a FULLTEXT index and a fallback to LIKE if the real catalog passes ~10,000 products or the cold search p95 exceeds 300 ms.

## Production settings (Stage F, Part 6)

- MySQL PDO options: `ATTR_TIMEOUT` from `DB_CONNECT_TIMEOUT` (default 5 s) and opt-in `ATTR_PERSISTENT` (`DB_PERSISTENT`, default off, because persistent connections need `max_connections` sized for every FPM worker). Emulated prepares stay off (framework default).
- `DB::prohibitDestructiveCommands()` is on in production, so a mistyped `migrate:fresh`/`db:wipe` cannot destroy the store's data.
- The default cache store stays `database` (no change to existing installs), but `docs/production-optimization.md` recommends `redis`: with `database` each warm catalog hit still costs about 12 cache-table queries.

## QA fixes (2026-12-07)

- KH-03: shipping zones, shipping methods and delivery-method selection were removed (owner decision). Migration `2026_12_07_000001` drops `shipping_zones`, `shipping_methods`, `orders.shipping_method_id` and `carts.delivery_method`/`country`. Orders keep `shipping_method_name`, `shipping_method_snapshot` and the stored shipping amounts as history. `/shipping/methods`, `PUT /cart/shipping` and `/bootstrap.shippingMethods` are gone; quotes keep `shipping: 0` and `shippingMethod: null` so the response shape is unchanged. Country-name lookup moved from `ShippingResolver` to `ClientCountry::isoCode()`. This supersedes the Shipping decisions above.
- KH-11: `?category=` matches the product's own category slug only. The fuzzy name match and the same-slug collection match were dropped; collection membership is `?collection=`.
- KH-13: `products.rating`/`review_count` are derived from approved reviews. `Review` model events (saved/deleted) recompute them; `php artisan products:sync-ratings` backfills. The admin fields are read-only. This supersedes the earlier "stored values, never recomputed" decisions. Store-wide `metrics.rating`/`reviewCount` fall back to the review aggregate when Store Settings leaves them empty.
- KH-09: `POST /contact` stores messages in `contact_messages` (throttle `contact`, 3/min per IP); admins read them in a list-only Filament resource with mark-read, reply (mailto) and delete. No mail is sent.
- KH-17: product search escapes `%`, `_` and `!` and uses `ESCAPE '!'` so wildcards are literal on both MySQL and SQLite.
- KH-24: quote/cart totals exclude lines that have issues; the lines stay listed in `items` and `issues`.
- KH-23: (superseded 2026-12-08) the NPR drift warning was removed along with conversion.

## QA fixes (2026-12-13)

- KH-01: delivery is worldwide. `PaymentMethod::region()` ties cash on delivery to Nepal and bank transfer (arranged by email after confirmation, no gateway) to every other country; `POST /orders` rejects a mismatch with 422 on `paymentMethod`.
- KH-02/KH-03: migration `2026_12_13_000001` removes the template placeholders from `pages` and adds `store_settings.phone_numbers`. The storefront renders contact details from Store settings, so page texts should not repeat them.
- KH-05: `/categories?featured=1` skips categories without an active product.
