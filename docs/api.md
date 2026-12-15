# Storefront API (`/api/v1`)

Public JSON API for the React storefront. No authentication. Every body (success and error) carries `"source": "LARAVEL_API"`. Tests in `tests/Feature/Api` and `tests/Unit/OrderPricingServiceTest.php` pin these contracts.

Conventions:

- **One currency per visitor.** Every amount is sent only in the visitor's currency, decided by the server from the client IP (`CF-IPCountry`, else GeoIP): NPR for Nepal, USD otherwise. Bodies with amounts carry `currency` (`USD|NPR`). The other region's price, and compare-at ("was") prices, are never sent. USD amounts are floats (2 decimals); NPR amounts are whole-rupee integers (entered by the admin, never converted). Orders use the currency they were placed in.
- `rating` and quantities are JSON numbers.
- "Omitted when empty" keys are left out, never `null`. Arrays are always present; `specifications` is always an object (`{}` when empty).
- Image URLs are absolute (built on `APP_URL`). Only active, non-deleted products/categories/collections are exposed.
- CORS: origins from `FRONTEND_URLS`, methods `GET, POST, PUT, PATCH, DELETE, OPTIONS`, headers `Content-Type, Accept, Idempotency-Key, X-Requested-With, Authorization, X-Guest-Token`, no credentials; preflights cached for 24 h.
- HTTP caching: public catalog GETs (products, categories, collections, reviews, pages, bootstrap) send an `ETag` and `Cache-Control: public, max-age=0, must-revalidate, s-maxage=60`; send `If-None-Match` to get an empty `304`. Any response that depends on the visitor's currency (bootstrap, products, cart, orders) adds `Vary: CF-IPCountry`; when the country came from a GeoIP lookup (no `CF-IPCountry` header) cacheable responses are `Cache-Control: private, max-age=0, must-revalidate` instead. The server cache keeps product responses per currency. Every other response is `Cache-Control: no-store, private`.
- Rate limits (per IP): all routes 120/min; `POST /orders` 10/min; `POST /newsletter/subscribe` 5/min; `GET /orders/{reference}` 20/min.

## Errors

```json
{ "message": "The given data was invalid.", "errors": { "shippingAddress.email": ["The shipping address.email field must be a valid email address."] }, "source": "LARAVEL_API" }
```

| Status | When | Body |
|---|---|---|
| 404 | unknown route/record | `{message, source}` (endpoint-specific bodies below) |
| 409 | stock/option conflict at checkout | `{message, code, issues, source}` |
| 422 | validation | `{message, errors: {field: string[]}, source}` |
| 429 | throttled | `{"message": "Too many requests. Please try again later.", source}` |
| 500 | anything else | `{"message": "Something went wrong. Please try again later.", source}`; no trace/SQL, even locally |

## Product object

Used by every endpoint that returns products (`App\Http\Resources\Api\ProductResource`).

```json
{
  "id": "kh-00001",
  "slug": "full-moon-chakra-singing-bowl-set-tuned-cdefgab",
  "name": "Full Moon Chakra Singing Bowl Set – Tuned CDEFGAB, Handmade Nepal Meditation Healing",
  "category": "Chakra Sets",
  "categorySlug": "chakra-set",
  "price": 902.99,
  "currency": "USD",
  "rating": 4.9,
  "reviewCount": 12,
  "image": "https://api.example.com/storage/catalog/chakra_bowl_set_1794811479723.jpg",
  "images": ["https://api.example.com/storage/catalog/chakra_bowl_set_1794811479723.jpg"],
  "shortDescription": "Complete 7-bowl Full Moon Chakra singing bowl set ...",
  "description": "Hand-hammered by Nepalese master artisans ...",
  "specifications": { "Origin": "Kathmandu, Nepal" },
  "colors": [{ "name": "Full Moon Bronze Patina", "hex": "#A87C4F" }],
  "sizes": [
    { "label": "Complete 7-Bowl Set (4–9 inch)", "price": 902.99, "stockStatus": "in_stock", "stockCount": 5 }
  ],
  "stockStatus": "in_stock",
  "stockCount": 5,
  "isBestseller": true,
  "isNewArrival": false,
  "collectionSlugs": ["chakra-set", "full-moon-bowl"]
}
```

`price` is in `currency` (a visitor in Nepal gets `"price": 121904, "currency": "NPR"`). `image` is `""` when there are no images. `stockStatus` is `in_stock | low_stock | out_of_stock`.

Each size is a variant with its own `price` (same currency) and stock. A product with sizes is priced and stocked per size: the product's `price` is the lowest size price, its `stockCount` the total of its sizes, and a cart line, quote or order is priced and stock-checked at the line's `size`. Lines that differ only by colour share their size's stock. A product without sizes (`"sizes": []`) uses its own `price` and stock.

## Catalog

### `GET /products` → 200

Query: `category`, `collection`, `search`, `minPrice`, `maxPrice` (inclusive, in the visitor's currency; `price_asc|price_desc` sort in it too), `minRating`, `inStockOnly` (`true|1`), `sort` (`featured|newest|bestseller|price_asc|price_desc|rating`), `ids` (comma-separated, returned in requested order), `limit` (1–100, default 100).

- `category`: ignored when `all`; else slug equals OR category name contains OR a collection slug equals (case-insensitive).
- `inStockOnly` excludes `low_stock`.
- `total` counts matches before `limit`.
- Optional pagination: `page` (default 1) and/or `perPage` (1–100, default 20). When either is sent, `limit` is ignored and the response gains a `meta` block (same shape as product reviews). Without them the response has no `meta` key.

```json
{ "products": [ /* Product */ ], "total": 41, "source": "LARAVEL_API" }
{ "products": [ /* 24 */ ], "total": 41, "meta": { "currentPage": 2, "lastPage": 2, "perPage": 24, "total": 41 }, "source": "LARAVEL_API" }
```

### `GET /products/featured | /products/bestsellers | /products/new-arrivals | /products/{idOrSlug}/related` → 200

`?limit=` default 4. Bestsellers/new arrivals fall back to the first products when none are flagged. Related: same category first, then any other product, never the current one.

```json
{ "products": [ /* Product */ ], "source": "LARAVEL_API" }
```

Related with unknown product → 404 `{"products": [], "message": "Product not found.", "source": "LARAVEL_API"}`.

### `GET /products/{idOrSlug}` → 200 | 404

```json
{ "product": { /* Product */ }, "source": "LARAVEL_API" }
```
```json
{ "product": null, "message": "Product not found.", "source": "LARAVEL_API" }
```

### `GET /categories[?featured=1]` → 200, `GET /categories/{slug}` → 200 | 404

```json
{
  "categories": [
    { "id": "all", "name": "All Offerings", "slug": "all" },
    { "id": "chakra-set", "name": "Chakra Sets", "slug": "chakra-set", "description": "..." }
  ],
  "source": "LARAVEL_API"
}
```

Single: `{"category": {...}, "source": ...}`; 404 `{"category": null, "message": "Category not found.", "source": ...}`. `/categories/all` works. `description` omitted when empty. `?featured=1` returns `all` plus only the categories featured for the nav (at most 5, set in the admin) that have an active product.

### `GET /collections[?featured=1]` → 200, `GET /collections/{slug}` → 200 | 404

```json
{
  "collections": [
    {
      "id": "chakra-set",
      "slug": "chakra-set",
      "name": "Chakra Sets",
      "description": "Full Moon & 7-chakra singing bowl sets ...",
      "image": "https://api.example.com/storage/collections/chakra_bowl_set_1794811479723.jpg",
      "itemCount": 11
    }
  ],
  "source": "LARAVEL_API"
}
```

`description` is `""` when empty; `image` falls back to the first product's first image, then `""`; `itemCount` counts active products. Single: `{"collection": {...}}`; 404 `{"collection": null, "message": "Collection not found.", ...}`.

### `GET /reviews[?featured=1&limit=3]` → 200

```json
{
  "reviews": [
    { "id": "rev-1", "author": "Jane", "date": "06 Nov, 2026", "rating": 4, "comment": "Good", "productTitle": "Professional Octave 4 Singing Bowl Set 4-7 inch, Nepal Handmade" }
  ],
  "source": "LARAVEL_API"
}
```

Approved only, `sort_order`.

### `GET /pages/{slug}` → 200 | 404

Slugs: `about`, `shipping` (delivery policy), `returns` (exchange policy), `privacy`, `terms`.

```json
{
  "page": { "slug": "terms", "title": "Terms & Conditions", "content": "<h2>Orders</h2><p>...</p>" },
  "source": "LARAVEL_API"
}
```

`content` is sanitized HTML from the admin rich text editor (Content → Pages), safe to inject as-is; `""` until staff write it. Image URLs in it are absolute. The admin refuses to save template placeholders (`Your Company Name`, `[Your …]`); the storefront shows the contact details from `/bootstrap` below each policy. 404 `{"page": null, "message": "Page not found.", ...}`.

## Store

### `GET /bootstrap` → 200

Cached 60 s per detected country; invalidated when store settings, team members, production partners or reviews are saved/deleted. `metrics.rating`/`reviewCount` fall back to the approved-review average/count when Store Settings leaves them empty. `detectedCountry` comes from the `CF-IPCountry` header when sent, otherwise from a cached server-side GeoIP lookup of the client IP (`null` when unknown or the lookup fails); `suggested` is `NPR` for `NP`, otherwise `USD`. Without the header the response is `Cache-Control: private, max-age=0, must-revalidate`.

```json
{
  "store": {
    "brandName": "Krisal Handicraft",
    "tagline": "Handmade in the Himalayas, Made for Your Peace",
    "location": "Kathmandu, Bagmati Province, Nepal",
    "currency": "USD",
    "metrics": { "rating": 4.5, "reviewCount": 12, "salesCount": 27, "admirersCount": 43, "tenureLabel": "30+ years of family craft", "totalListingsCount": 139 },
    "promotion": { "bannerHeadline": "30% Off · Free Worldwide Delivery", "announcementDate": "07 Jan, 2026", "announcementTitle": "Grab the Discount Now", "announcementText": "...", "shippingHighlight": "Free delivery available across listed items" },
    "brandAssets": { "logoPath": "https://api.example.com/storage/branding/logo.jpg", "heroImage": "https://...", "workshopImage": "https://..." },
    "hero": {
      "kicker": "Kathmandu, Nepal · Handcrafted Sound Healing & Meditation Instruments",
      "title": "Handmade in the Himalayas, Made for Your Peace",
      "subtitle": "...",
      "primaryCta": { "label": "Shop Collection", "to": "/shop" },
      "secondaryCta": { "label": "Explore Chakra Sets", "to": "/shop?category=chakra-set" }
    },
    "about": {
      "headline": "...", "locationLabel": "...", "storyParagraphs": ["..."],
      "teamMembers": [{ "name": "Dinesh Ghale", "role": "Owner", "bio": "..." }],
      "productionPartners": [{ "name": "Nepalese Arts & Craft Export", "location": "Kathmandu, Nepal", "description": "..." }]
    },
    "contact": { "location": "...", "email": "support@krisalhandicraft.com", "phones": ["+977 9841000000"], "socialLinks": { "instagram": "...", "facebook": "..." } }
  },
  "currency": { "base": "USD", "detectedCountry": "NP", "suggested": "NPR" },
  "paymentMethods": [
    { "id": "cod", "name": "Cash on Delivery", "description": "Pay in person after inspecting your handcrafted instrument upon arrival.", "region": "nepal" },
    { "id": "bank_transfer", "name": "International Bank Transfer", "description": "We email you the bank details once we have confirmed your order. Nothing to pay now.", "region": "international" }
  ],
  "countries": { "AF": "Afghanistan", "NP": "Nepal" },
  "source": "LARAVEL_API"
}
```

### `POST /contact` → 201 | 422 | 429

Throttle `contact` (3/min per IP). Stored in `contact_messages` and listed in admin under Content › Contact messages.

```json
{ "name": "Asha", "email": "asha@example.com", "message": "Do you ship to Canada?" }
```

Rules: `name` 2–100, `email` email ≤190, `message` 10–5000 (all trimmed). 201 body:

```json
{ "sent": true, "message": "Thank you for reaching out. We will reply by email soon.", "source": "LARAVEL_API" }
```

### `POST /newsletter/subscribe` → 201 | 200 | 422

```json
{ "email": "a@b.com", "source": "home" }
```

`source` is optional, `home|footer` (default `home`), and is stored on the subscriber. 201 for a new subscriber, 200 if it already existed (re-subscribes). Body both times:

```json
{ "subscribed": true, "message": "Thank you for subscribing to Krisal Handicraft updates.", "source": "LARAVEL_API" }
```

## Cart and checkout

### `POST /cart/quote` → 200 | 422

Stateless; the cart lives in the browser. 422 only for a malformed body (`items` 1–50, `quantity` integer 1–99).

```json
{
  "items": [
    { "lineId": "kh-00001_full moon bronze patina_complete 7-bowl set (4–9 inch)", "productId": "kh-00001",
      "color": "Full Moon Bronze Patina", "size": "Complete 7-Bowl Set (4–9 inch)", "quantity": 1, "addedAt": 1763400000000 }
  ],
  "couponCode": "KRISAL10"
}
```

```json
{
  "items": [
    {
      "lineId": "kh-00001_full moon bronze patina_complete 7-bowl set (4–9 inch)",
      "productId": "kh-00001",
      "color": "Full Moon Bronze Patina",
      "size": "Complete 7-Bowl Set (4–9 inch)",
      "quantity": 1,
      "addedAt": 1763400000000,
      "product": { /* Product */ },
      "price": 902.99,
      "lineTotal": 902.99
    }
  ],
  "totals": {
    "subtotal": 902.99, "shipping": 0, "estimatedTax": 0, "discount": 90.3, "total": 812.69,
    "shippingMethod": null
  },
  "coupon": { "code": "KRISAL10", "type": "percent", "value": 10, "label": "KRISAL10 (10% Off)" },
  "couponError": null,
  "issues": [],
  "currency": "USD",
  "source": "LARAVEL_API"
}
```

- Missing/inactive products are dropped from `items` and reported in `issues`; other problem lines stay in `items` and are also reported.
- Issue shape: `{ "lineId", "productId", "code": "unavailable|out_of_stock|insufficient_stock|invalid_color|invalid_size", "message", "available": number|null }`.
- Invalid/expired/ineligible coupon: `coupon: null`, `discount: 0`, `couponError: "Invalid or expired coupon code."` (or the minimum-order message), still 200.
- Lines with an issue stay in `items` but are left out of `subtotal`/`total` (both currencies); `POST /orders` still answers 409 for them.
- Shipping was removed (2026-12-07): `shipping` is always 0 and `shippingMethod` is always `null`; the keys stay for compatibility. `deliveryMethod`/`country` in the body are ignored. Coupon eligibility is decided in USD.

### `POST /orders` → 201 | 200 (idempotent replay) | 409 | 422 | 429

Optional header `Idempotency-Key` (≤ 100 chars). Client totals, prices and card fields are ignored and never stored.

```json
{
  "items": [ { "productId": "kh-00001", "color": "Full Moon Bronze Patina", "size": "Complete 7-Bowl Set (4–9 inch)", "quantity": 1 } ],
  "couponCode": "KRISAL10",
  "deliveryMethod": "standard",
  "paymentMethod": "cod",
  "currency": "NPR",
  "shippingAddress": {
    "fullName": "Bijay Shrestha", "email": "bijay@example.com", "phone": "9841000000",
    "address": "Thamel Marg 12", "city": "Kathmandu", "province": "Bagmati Province",
    "postalCode": "44600", "country": "Nepal", "orderNotes": "Call upon arrival"
  },
  "useShippingForBilling": true,
  "billingAddress": null
}
```

Validation (422, dot keys): `shippingAddress.fullName` 2–80, `.email` email ≤190, `.phone` 7–18, `.address` ≥5, `.city`/`.province`/`.postalCode` ≥2, `.country` known name or ISO-2, `.orderNotes` ≤400; `paymentMethod` `cod` for delivery in Nepal, `bank_transfer` for every other country (the order currency comes from the visitor's IP; a `currency` field is ignored); when `useShippingForBilling` is false, `billingAddress.fullName` ≥2, `.address` ≥5, `.city` ≥2 are required. An invalid coupon is a 422 on `couponCode`.

201 body (also returned by an idempotent replay with 200 and by `GET /orders/{reference}`):

```json
{
  "success": true,
  "order": {
    "orderReference": "KRISAL-2026-00001",
    "createdAt": "2026-11-20T10:15:30+00:00",
    "items": [ /* quote item objects, lineId = "{productId}_{color|default}_{size|standard}" lowercased, addedAt = 0 */ ],
    "totals": { "subtotal": 121904, "shipping": 0, "estimatedTax": 0, "discount": 12190, "total": 109714, "shippingMethod": null },
    "currency": "NPR",
    "shippingAddress": { "fullName": "Bijay Shrestha", "email": "bijay@example.com", "phone": "9841000000", "address": "Thamel Marg 12", "city": "Kathmandu", "province": "Bagmati Province", "postalCode": "44600", "country": "Nepal", "orderNotes": "Call upon arrival" },
    "billingAddress": { "fullName": "Bijay Shrestha", "address": "Thamel Marg 12", "city": "Kathmandu", "province": "Bagmati Province", "postalCode": "44600", "country": "Nepal" },
    "deliveryMethod": "standard",
    "paymentMethod": "cod",
    "paymentStatus": "pending",
    "status": "Order Placed — Hand-Packed in Kathmandu Atelier",
    "statusCode": "pending",
    "isSimulated": false,
    "message": "Your order has been received. We will contact you to confirm payment and dispatch details."
  },
  "source": "LARAVEL_API"
}
```

`status` per `statusCode`: `pending` "Order Placed — Hand-Packed in Kathmandu Atelier", `processing` "Preparing Your Order in Kathmandu", `shipped` "Shipped — On Its Way to You", `delivered` "Delivered — Enjoy Your Practice", `cancelled` "Order Cancelled". `orderNotes` omitted when empty.

409 body:

```json
{
  "message": "Some items in your cart are no longer available.",
  "code": "insufficient_stock",
  "issues": [ { "lineId": "kh-00001_full moon bronze patina_standard", "productId": "kh-00001", "code": "insufficient_stock", "message": "Only 5 left in stock.", "available": 5 } ],
  "source": "LARAVEL_API"
}
```

`code` is `insufficient_stock` (also for out-of-stock), `unavailable` or `invalid_option`.

### `GET /orders/{reference}?email=...` → 200 | 404

Same `{success, order, source}` body when the customer email matches (case-insensitive). Unknown reference, missing or wrong email all return:

```json
{ "message": "Order not found.", "source": "LARAVEL_API" }
```

---

# Part 2: accounts, server cart, wishlist, history, reviews, misc

## Auth and identity

- **Customer auth:** `Authorization: Bearer <token>` from register/login (Sanctum, guard `customer`). Tokens expire after `SANCTUM_EXPIRATION` minutes (default 30 days). Staff (`/admin`) accounts are separate and cannot use these tokens.
- **Guest identity:** `X-Guest-Token: <uuid v4>` generated by the browser (`crypto.randomUUID()`). It identifies a guest cart/wishlist; it is not authentication. Malformed → 422 on `X-Guest-Token`.
- Cart and wishlist endpoints use the Bearer customer when a valid token is sent, else the guest token. Neither → 422 `{"message": "X-Guest-Token header is required.", "code": "guest_token_required", "source": "LARAVEL_API"}`.
- Missing/invalid token on an auth-only route → 401 `{"message": "Unauthenticated.", "source": "LARAVEL_API"}`.
- Auth levels below: **public**, **auth** (Bearer required), **verified** (Bearer + verified email, else 403 `{"message": "Please verify your email to view your orders.", "code": "email_unverified"}`), **guest|auth** (either identity).

Rate limits (per IP unless noted): login 5/min per email+IP, register 5/min, forgot/reset 5/min, send-code 3/min per customer, cart 60/min, wishlist 60/min, review submit 5/hour per customer, newsletter 5/min.

## Customer object

```json
{ "id": "12", "name": "Bijay Shrestha", "email": "bijay@example.com", "phone": "", "country": "NP", "emailVerified": false, "createdAt": "2026-11-20T10:15:30+00:00" }
```

`phone`/`country` are `""` when unset; `country` is the ISO-2 code.

## Accounts

| Method | Path | Auth | Body | Success | Errors |
|---|---|---|---|---|---|
| POST | `/auth/register` | public | `{name, email, phone?, country?, password, passwordConfirmation}` | 201 token body | 422 (`email`: "This email is already registered."; password min 8 with letters and numbers) |
| POST | `/auth/login` | public | `{email, password}` | 200 token body | 422 generic credentials error, 429 |
| POST | `/auth/logout` | auth | – | 200 `{"message": "Logged out."}` | 401 |
| POST | `/auth/email/send-code` | auth | – | 200 `{"message": "A verification code has been sent."}` | 429 |
| POST | `/auth/email/verify` | auth | `{code: "123456"}` | 200 `{customer}` | 422 on `code` (wrong, expired after 15 min, or 5 failed attempts) |
| POST | `/auth/forgot-password` | public | `{email}` | always 200 `{"message": "If that email exists, a reset link has been sent."}` | 422 malformed email |
| POST | `/auth/reset-password` | public | `{email, token, password, passwordConfirmation}` | 200 `{"message": "Password has been reset."}` (all tokens revoked) | 422 on `token` |
| GET | `/me` | auth | – | 200 `{customer}` | |
| PATCH | `/me` | auth | any of `{name, phone, country}` (email cannot change) | 200 `{customer}` | 422 |
| PUT | `/me/password` | auth | `{currentPassword, password, passwordConfirmation}` | 200 `{"message": "Password updated."}` (other tokens revoked) | 422 on `currentPassword` |

Token body (register 201 / login 200):

```json
{ "customer": { /* Customer */ }, "token": "3|AbC...", "tokenType": "Bearer", "expiresAt": "2027-01-01T10:15:30+00:00", "emailVerificationRequired": true, "source": "LARAVEL_API" }
```

Registering with an email that only has guest orders claims that customer row (its orders become the account's), but the email stays unverified until the code is entered.

Wrong login (same body for unknown email, wrong password and guest-only email):

```json
{ "message": "These credentials do not match our records.", "errors": { "email": ["These credentials do not match our records."] }, "source": "LARAVEL_API" }
```

The reset email links to `FRONTEND_URL/reset-password?token=...&email=...`.

## Addresses (auth)

```json
{ "id": "5", "label": "Home", "fullName": "Bijay Shrestha", "phone": "9841000000", "address": "Thamel Marg 12", "city": "Kathmandu", "province": "Bagmati Province", "postalCode": "44600", "country": "Nepal", "isDefault": true }
```

`label` is omitted when empty. Validation is identical to the checkout shipping address. Max 10 (422 on `address`). The first address becomes the default; there is always exactly one default; deleting the default promotes the oldest remaining one. Other customers' ids → 404.

| Method | Path | Body | Success |
|---|---|---|---|
| GET | `/me/addresses` | – | 200 `{addresses: [...]}` (default first) |
| POST | `/me/addresses` | address fields + optional `isDefault` | 201 `{address}` |
| PATCH | `/me/addresses/{id}` | any address fields + optional `isDefault: true` | 200 `{address}` |
| DELETE | `/me/addresses/{id}` | – | 200 `{"message": "Address deleted."}` |
| POST | `/me/addresses/{id}/default` | – | 200 `{address}` |

## Server cart (guest|auth, throttle `cart`)

Every cart endpoint returns the same body: the `/cart/quote` body plus `itemCount`. Prices are always computed live.

```json
{
  "items": [ /* EnrichedCartItem; lineId = lowercase "{productId}_{color|default}_{size|standard}", addedAt = epoch ms */ ],
  "itemCount": 1,
  "totals": { "subtotal": 902.99, "shipping": 0, "estimatedTax": 0, "discount": 0, "total": 902.99, "shippingMethod": null },
  "currency": "USD",
  "coupon": null,
  "couponError": null,
  "issues": [],
  "source": "LARAVEL_API"
}
```

| Method | Path | Body / query | Success | Errors |
|---|---|---|---|---|
| GET | `/cart` | – | 200 | |
| POST | `/cart/items` | `{productId, color?, size?, quantity? = 1}` (adds up, max 99 per line) | 201 | 404 `{"message": "Product not found."}`; 422 on `color`/`size`; 409 `insufficient_stock` / `out_of_stock` with `issues` |
| PATCH | `/cart/items` | `{lineId, quantity}` (0 removes) | 200 | 404 "Cart item not found."; 409 when increasing past stock |
| DELETE | `/cart/items?lineId=<url-encoded>` | – | 200 | 404 |
| DELETE | `/cart` | – | 200 (empty cart) | |
| PUT | `/cart/coupon` | `{code}` | 200 | 422 `{"errors": {"code": ["Invalid or expired coupon code."]}}` |
| DELETE | `/cart/coupon` | – | 200 | |
| POST | `/cart/import` | `{items: [{productId, color?, size?, quantity}]}` | 200 (unknown/inactive products skipped) | 422 malformed |
| POST | `/cart/merge` | auth + `X-Guest-Token` | 200 (quantities summed, capped at 99; customer's coupon kept, else the guest's; guest cart deleted; idempotent) | 401, 422 `guest_token_required` |

409 example:

```json
{ "message": "Only 5 left in stock.", "code": "insufficient_stock", "issues": [ { "lineId": "kh-00001_bronze_standard", "productId": "kh-00001", "code": "insufficient_stock", "message": "Only 5 left in stock.", "available": 5 } ], "source": "LARAVEL_API" }
```

`POST /orders` (Part 1) additions: when `items` is empty or absent, the requester's server cart supplies the items, the coupon (unless `couponCode` is in the body) and the delivery method (unless sent). The cart is cleared in the same transaction as the order and left untouched if checkout fails. An empty cart too → 422 on `items`. With a Bearer token the order belongs to that customer.

Guest carts idle for 30 days are deleted by the daily `carts:prune` command.

## Wishlist (guest|auth, throttle `wishlist`)

```json
{ "ids": ["kh-00001"], "products": [ /* Product, in the order added, active only */ ], "count": 1, "source": "LARAVEL_API" }
```

| Method | Path | Body | Success | Errors |
|---|---|---|---|---|
| GET | `/wishlist` | – | 200 | |
| POST | `/wishlist/items` | `{productId}` (idempotent) | 200 | 404 "Product not found." |
| DELETE | `/wishlist/items/{productId}` | – | 200 | |
| DELETE | `/wishlist` | – | 200 (empty) | |
| POST | `/wishlist/sync` | `{ids: [...]}` (unknown ids ignored) | 200 | 422 |
| POST | `/wishlist/merge` | auth + `X-Guest-Token` | 200 (union; guest rows deleted) | 401, 422 |

## Order history (verified)

`GET /me/orders?page=1&perPage=10` (`perPage` 1–50, newest first):

```json
{
  "orders": [
    { "orderReference": "KRISAL-2026-00001", "createdAt": "2026-11-20T10:15:30+00:00",
      "status": "Order Placed — Hand-Packed in Kathmandu Atelier", "statusCode": "pending",
      "paymentStatus": "pending", "paymentMethod": "cod", "currency": "NPR", "itemCount": 2,
      "total": 109714 }
  ],
  "meta": { "currentPage": 1, "lastPage": 1, "perPage": 10, "total": 1 },
  "source": "LARAVEL_API"
}
```

`GET /me/orders/{reference}` → 200 `{ "order": { /* Part 1 order object */ }, "canCancel": true, "source": ... }`; another customer's order → 404.

`POST /me/orders/{reference}/cancel` → 200 `{ "success": true, "order": {...}, "source": ... }`. Allowed only while `statusCode` and `paymentStatus` are both `pending`. It restocks every item, gives the coupon use back and marks pending payments failed. Otherwise 409 `{"message": "This order can no longer be cancelled.", "code": "order_not_cancellable", "source": ...}`.

## Reviews

`GET /products/{idOrSlug}/reviews?page=1&perPage=10` (public, approved only, newest first):

```json
{
  "reviews": [ { "id": "rev-1", "author": "Jane", "date": "06 Nov, 2026", "rating": 5, "comment": "...", "productTitle": "..." } ],
  "meta": { "currentPage": 1, "lastPage": 1, "perPage": 10, "total": 1 },
  "summary": { "average": 4.8, "count": 10, "distribution": { "5": 8, "4": 2, "3": 0, "2": 0, "1": 0 } },
  "source": "LARAVEL_API"
}
```

Unknown product → 404 `{"reviews": [], "message": "Product not found.", "source": ...}`.

`POST /products/{idOrSlug}/reviews` (verified, 5 per hour) with body `{rating: 1-5, comment: 10-1000 chars}` (HTML stripped, trimmed) → 201:

```json
{ "review": { "id": "rev-42", "author": "Bijay S.", "date": "20 Nov, 2026", "rating": 5, "comment": "...", "productTitle": "...", "status": "pending" }, "message": "Thank you! Your review will appear after moderation.", "source": "LARAVEL_API" }
```

A second review of the same product → 422 on `review`. With `REVIEWS_REQUIRE_PURCHASE=true`, customers without a non-cancelled order containing the product → 422 on `review`. Pending reviews appear in the Filament moderation queue.

`GET /me/reviews` (auth) → `{ "reviews": [ /* as above, with status */ ], "source": ... }`.

## Misc (public)

- `GET /health` → `{ "status": "ok", "time": "2026-12-02T10:00:00+00:00", "source": "LARAVEL_API" }`
- `GET /currency` → `{ "base": "USD", "detectedCountry": null, "suggested": "USD", "source": "LARAVEL_API" }` (same rules as `/bootstrap`)
- `POST /newsletter/unsubscribe` with body `{email, token}`, where `token = hash_hmac('sha256', lowercase(email), APP_KEY)` (`NewsletterSubscriber::unsubscribeToken()`). Always 200 `{ "unsubscribed": true, "message": "You have been unsubscribed from Krisal Handicraft updates.", "source": ... }`.

**Payments:** online gateways (eSewa, Khalti, Fonepay, Stripe) are not implemented. Every order is created with `paymentStatus: "pending"`, and staff settle payment in the admin.
