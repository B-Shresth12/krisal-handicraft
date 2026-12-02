# Index map

Which index serves which query. New indexes come from `2026_12_03_000001_add_storefront_performance_indexes` (names ending `_idx`); all others predate this stage. Every storefront catalog query filters `is_active = 1 AND deleted_at IS NULL` (soft deletes), so those equality columns lead the composite indexes and the sort columns follow. InnoDB appends the primary key to every secondary index, which serves the `id` tie-breaker of every sort.

## products

| Index | Columns | Serves |
|---|---|---|
| `products_active_sort_idx` (new) | is_active, deleted_at, sort_order | `GET /products` default/`featured` sort, `/products/featured`, count of active products, related "fill" query |
| `products_active_price_idx` (new) | is_active, deleted_at, price, sort_order | `sort=price_asc`, `minPrice`/`maxPrice` range |
| `products_active_price_desc_idx` (new) | is_active, deleted_at, price DESC, sort_order | `sort=price_desc` (mixed direction, no filesort) |
| `products_active_bestseller_idx` (new) | is_active, deleted_at, is_bestseller DESC, sort_order | `sort=bestseller`, `/products/bestsellers` |
| `products_active_new_arrival_idx` (new) | is_active, deleted_at, is_new_arrival DESC, sort_order | `sort=newest`, `/products/new-arrivals` |
| `products_active_rating_idx` (new) | is_active, deleted_at, rating DESC, sort_order | `sort=rating`, `minRating` |
| `products_category_active_sort_idx` (new) | is_active, deleted_at, category_id, sort_order | `/products/{id}/related` (same category, natural order) |
| `products_public_id_unique` | public_id | product detail, `ids=`, cart/quote/order/wishlist product lookups |
| `products_slug_unique` | slug | product detail by slug |
| `products_category_id_foreign` | category_id | FK, admin category filter |
| `products_is_active_index`, `products_sort_order_index`, `products_price_index`, `products_is_bestseller_index`, `products_is_new_arrival_index`, `products_stock_quantity_index` | single columns | admin filters/sorts (Inventory page low-stock filter uses `stock_quantity`) |

`products_category_active_sort_idx` deliberately does not start with `category_id`: on MySQL, an index that starts with an FK column silently replaces the implicit FK index (`products_category_id_foreign`), which the hard rules forbid.

## Product children

| Table | Index | Serves |
|---|---|---|
| product_images | `product_images_product_sort_idx` (new) (product_id, sort_order) | eager load `images` ordered by sort_order; collection image fallback |
| product_colors | `product_colors_product_sort_idx` (new) | eager load `colors` |
| product_sizes | `product_sizes_product_sort_idx` (new) | eager load `sizes` |
| product_specifications | `product_specifications_product_sort_idx` (new) | eager load `specifications` |
| (each) | existing `(product_id, path/name/label)` unique | admin duplicate guard; FK |

## categories / collections / collection_product

| Index | Serves |
|---|---|
| `categories_active_sort_idx` (new) (is_active, sort_order) | `GET /categories` |
| `categories_slug_unique` | `GET /categories/{slug}`, `category=` filter subquery |
| `collections_active_sort_idx` (new) (is_active, sort_order) | `GET /collections` |
| `collections_slug_unique` | `GET /collections/{slug}`, `collection=` filter |
| `collection_product` PRIMARY (collection_id, product_id) | collection → products (itemCount, filter) |
| `collection_product_product_id_foreign` (product_id) | product → collections eager load. InnoDB stores the PK (collection_id) in this secondary index, so it already behaves as (product_id, collection_id); no extra index added. |

## reviews

| Index | Serves |
|---|---|
| `reviews_status_sort_idx` (new) (status, sort_order) | `GET /reviews` (approved, sort_order) |
| `reviews_status_featured_sort_idx` (new) (status, is_featured, sort_order) | `GET /reviews?featured=1` |
| `reviews_product_status_reviewed_idx` (new) (product_id, status, reviewed_at) | `GET /products/{id}/reviews` (approved, newest first) and its summary aggregate |
| `reviews_product_id_status_index` | FK, admin filter |
| `reviews_customer_id_product_id_unique` | one review per customer; `GET /me/reviews` |
| `reviews_status_reviewed_at_index`, `reviews_is_featured_sort_order_index` | admin moderation queue |

The task suggested `(product_id, status, sort_order)`; the product review listing actually sorts by `reviewed_at`, so the index follows the real query.

## orders / order_items / payments / stock_movements

| Index | Serves |
|---|---|
| `orders_customer_placed_idx` (new) (customer_id, placed_at) | `GET /me/orders` (newest first), purchase gate for reviews |
| `orders_customer_id_foreign` | FK (explicit; kept) |
| `orders_reference_unique` | order lookup, `/me/orders/{reference}` |
| `orders_idempotency_key_unique` | checkout replay |
| `orders_status_placed_at_index`, `orders_payment_status_placed_at_index`, `orders_placed_at_index`, `orders_shipping_country_index` | admin order filters, dashboard widgets |
| `order_items_order_id_product_id_index` | receipt items; best-selling aggregation joins |
| `order_items_product_id_foreign` | best-selling aggregation by product, review purchase gate |
| `payments_order_id_status_index` | cancellation (pending payments of an order) |
| `stock_movements_product_id_created_at_index` | stock history per product |

Not added: unique `payments (provider, gateway_reference)` because payment gateways (and the `gateway_reference` column) were dropped from scope; `payment_webhook_events` does not exist for the same reason.

## Commerce lookups

| Table | Index | Serves |
|---|---|---|
| coupons | `coupons_code_unique` | coupon lookup (`code = UPPER(input)`; codes are stored upper-case) |
| customers | `customers_email_unique` | checkout upsert, login, password reset |
| carts | `carts_token_unique`, `carts_customer_id_unique` | `GET /cart` by guest token / customer |
| carts | `carts_last_activity_at_index` | `carts:prune` |
| cart_items | `cart_items_cart_id_product_id_color_size_unique` | items of a cart, add/merge upserts |
| wishlist_items | `wishlist_items_customer_id_product_id_unique`, `wishlist_items_guest_token_product_id_unique` | wishlist by owner, idempotent insert |
| newsletter_subscribers | `newsletter_subscribers_email_unique` | subscribe/unsubscribe |
| customer_addresses | `customer_addresses_customer_id_is_default_index` | address book |
| email_verification_codes | `email_verification_codes_customer_id_index` | verify code |
| shipping_zones / shipping_methods | `(sort_order, is_active)`, `(shipping_zone_id, code)` unique | zone resolution (tiny tables, loaded whole) |

## Possibly redundant (listed only, not dropped)

- `products_is_active_index`, `products_sort_order_index`, `products_price_index`, `products_is_bestseller_index`, `products_is_new_arrival_index` are left-prefix-or-subset duplicates of the new composites for storefront queries; the admin may still use them for single-column filters.
- `reviews_product_id_status_index` is a prefix of `reviews_product_status_reviewed_idx`.
- `order_items_product_id_foreign` vs a future (product_id, order_id) index: none needed today.
