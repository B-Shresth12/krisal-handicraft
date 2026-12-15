# Database schema

All tables are created by additive migrations under `database/migrations`. The
local MySQL database is never rebuilt; every migration has a real `down()`.

## Catalog

| Table | Purpose | Key columns |
| --- | --- | --- |
| `categories` | Top-level product grouping | `slug` unique, `name`, `description`, `sort_order`, `is_active` |
| `collections` | Curated cross-category groups | `slug` unique, `name`, `image_path`, `is_featured`, `sort_order`, `is_active` |
| `products` | Sellable items | `public_id` and `slug` unique, `price`/`price_npr`, `compare_at_price`/`compare_at_price_npr`, `category_id`, `stock_quantity`, `rating`, `review_count`, flags, `sort_order`, soft deletes |
| `collection_product` | Many-to-many pivot | composite primary key (`collection_id`, `product_id`) |
| `product_images` | Product gallery | `product_id`, `path`, `alt_text`, `sort_order`, unique (`product_id`, `path`) |
| `product_colors` | Colour options | `product_id`, `name`, `hex`, unique (`product_id`, `name`) |
| `product_sizes` | Sellable variants | `product_id`, `label`, `price`, `price_npr`, `stock_quantity`, unique (`product_id`, `label`). A product with sizes is priced and stocked per size; its own `price`/`price_npr`/`stock_quantity` then hold the lowest size prices and the total stock (`Product::syncFromSizes`), which listings, filters and low-stock checks read |
| `product_specifications` | Specification rows | `product_id`, `label`, `value`, unique (`product_id`, `label`) |

USD columns are always required. `*_npr` columns are optional whole-rupee
overrides; when null the effective NPR value is derived through
`CurrencyConverter`.

## Store content

| Table | Purpose | Key columns |
| --- | --- | --- |
| `store_settings` | Single settings row | `usd_to_npr_rate`, brand/contact/social fields, hero fields, promotion fields, about fields, `about_story_paragraphs` JSON, metric fields, image paths |
| `team_members` | People behind the workshop | `name`, `role`, `bio`, `photo`, `sort_order`, `is_active` |
| `pages` | Storefront content pages; rows are fixed and created by the migration | `slug` unique (the storefront route), `title`, `content` rich text HTML |
| `production_partners` | Workshops/manufacturers | `name`, `location`, `description`, `logo`, `sort_order`, `is_active` |

## Shipping and marketing

| Table | Purpose | Key columns |
| --- | --- | --- |
| `shipping_zones` | Geographic shipping groups | `name`, `is_worldwide`, `countries` JSON, `sort_order`, `is_active` |
| `shipping_methods` | Delivery options inside a zone | `shipping_zone_id`, `code` unique per zone, `name`, `delivery_time`, `price`/`price_npr`, `free_threshold`/`free_threshold_npr`, `sort_order`, `is_active` |
| `coupons` | Discount codes | `code` unique uppercase, `type` (`percent`/`fixed`), `value`/`value_npr`, `min_subtotal`/`min_subtotal_npr`, `max_uses`, `max_uses_per_email`, `used_count`, `starts_at`, `expires_at`, `is_active` |
| `reviews` | Product reviews | `source_ref` unique, `product_id` nullable, `product_title`, `product_public_id`, `author_name`, `rating`, `title`, `comment`, `reviewed_at`, `status`, `source`, `is_featured`, `sort_order` |
| `newsletter_subscribers` | Newsletter list | `email` unique lowercase, `name`, `status`, `source`, `subscribed_at`, `unsubscribed_at` |

At most one active worldwide shipping zone is allowed, enforced by form
validation. Approving a review never recalculates `products.rating` or
`products.review_count`.

## Sales and inventory

| Table | Purpose | Key columns |
| --- | --- | --- |
| `customers` | Buyers, including guests | `name`, `email` unique, `phone`, `country` |
| `orders` | Order header and money snapshots | `reference` unique, `customer_id`, `coupon_id`, `coupon_code`, `shipping_method_id`, `shipping_method_name`, `status`, `payment_status`, `payment_provider`, `display_currency`, `exchange_rate`, five USD/NPR amount pairs, `shipping_address` JSON, `billing_address` JSON, `shipping_country`, `notes`, `placed_at`, `ip_address`, soft deletes |
| `order_items` | Immutable line items | `order_id` cascade, `product_id` nullable, `product_size_id` nullable (restocks the right size), `product_public_id`, `product_name`, `color_name`, `size_label`, `quantity`, `unit_price_usd/npr`, `line_total_usd/npr` |
| `payments` | Gateway payments | `order_id`, `provider`, `status`, `amount_usd`, `amount_npr`, `transaction_reference`, `payload` JSON (non-sensitive only), `paid_at` |
| `order_counters` | Per-year order numbering | `year` primary key, `last_number` |
| `stock_movements` | Audit trail for stock | `product_id`, `product_size_id` (null for a product without sizes), `delta`, `quantity_after`, `reason`, `order_id`, `user_id`, `note` |

Order amounts are written once when the order is placed and are never
recalculated in the admin. No card number, CVV, or other raw payment credential
is stored anywhere; `payments.payload` is limited to non-sensitive gateway
metadata.

## Relationships

```mermaid
erDiagram
    CATEGORIES ||--o{ PRODUCTS : contains
    COLLECTIONS ||--o{ COLLECTION_PRODUCT : groups
    PRODUCTS ||--o{ COLLECTION_PRODUCT : belongs_to
    PRODUCTS ||--o{ PRODUCT_IMAGES : has
    PRODUCTS ||--o{ PRODUCT_COLORS : has
    PRODUCTS ||--o{ PRODUCT_SIZES : has
    PRODUCTS ||--o{ PRODUCT_SPECIFICATIONS : has
    PRODUCTS ||--o{ REVIEWS : receives
    PRODUCTS ||--o{ ORDER_ITEMS : ordered_as
    PRODUCTS ||--o{ STOCK_MOVEMENTS : tracks

    CUSTOMERS ||--o{ ORDERS : places
    COUPONS ||--o{ ORDERS : discounts
    SHIPPING_ZONES ||--o{ SHIPPING_METHODS : offers
    SHIPPING_METHODS ||--o{ ORDERS : ships_with
    ORDERS ||--o{ ORDER_ITEMS : contains
    ORDERS ||--o{ PAYMENTS : paid_by
    ORDERS ||--o{ STOCK_MOVEMENTS : restocks
    USERS ||--o{ STOCK_MOVEMENTS : acts_on

    ORDERS {
        bigint id PK
        string reference UK
        bigint customer_id FK
        bigint coupon_id FK
        bigint shipping_method_id FK
        string status
        string payment_status
        string payment_provider
        decimal total_usd
        decimal total_npr
        timestamp placed_at
    }
    ORDER_ITEMS {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        int quantity
        decimal unit_price_usd
        decimal line_total_usd
    }
    PAYMENTS {
        bigint id PK
        bigint order_id FK
        string provider
        string status
        decimal amount_usd
        timestamp paid_at
    }
    PRODUCTS {
        bigint id PK
        string public_id UK
        string slug UK
        bigint category_id FK
        decimal price
        decimal price_npr
        int stock_quantity
        decimal rating
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint product_id FK
        bigint order_id FK
        bigint user_id FK
        int delta
        int quantity_after
        string reason
    }
```

`store_settings`, `team_members`, `production_partners`, `newsletter_subscribers`
and `order_counters` are standalone tables. Laravel's own `users`,
`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`,
`job_batches` and `failed_jobs` tables remain in place and are managed by the
framework.
