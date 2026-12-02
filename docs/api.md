# Storefront API (`/api/v1`)

Public JSON API for the React storefront. No authentication. Every body (success and error) carries `"source": "LARAVEL_API"`. Tests in `tests/Feature/Api` and `tests/Unit/OrderPricingServiceTest.php` pin these contracts.

Conventions:

- Amounts, `rating`, quantities are JSON numbers. USD amounts are floats (2 decimals); NPR amounts are whole-rupee integers (effective NPR = override, else `CurrencyConverter`).
- "Omitted when empty" keys are left out, never `null`. Arrays are always present; `specifications` is always an object (`{}` when empty).
- Image URLs are absolute (built on `APP_URL`). Only active, non-deleted products/categories/collections are exposed.
- CORS: origins from `FRONTEND_URLS`, methods `GET, POST, OPTIONS`, headers `Content-Type, Accept, Idempotency-Key, X-Requested-With`, no credentials.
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
  "id": "4491026831",
  "etsyListingId": "4491026831",
  "etsyUrl": "https://www.etsy.com/listing/4491026831/full-moon-chakra-singing-bowl-set-tuned",
  "slug": "full-moon-chakra-singing-bowl-set-tuned-cdefgab",
  "name": "Full Moon Chakra Singing Bowl Set – Tuned CDEFGAB, Handmade Nepal Meditation Healing",
  "category": "Chakra Sets",
  "categorySlug": "chakra-set",
  "price": 902.99,
  "originalPrice": 1289.99,
  "priceNpr": 121904,
  "originalPriceNpr": 174149,
  "rating": 4.9,
  "reviewCount": 12,
  "image": "https://api.example.com/storage/catalog/chakra_bowl_set_1794811479723.jpg",
  "images": ["https://api.example.com/storage/catalog/chakra_bowl_set_1794811479723.jpg"],
  "shortDescription": "Complete 7-bowl Full Moon Chakra singing bowl set ...",
  "description": "Hand-hammered by Nepalese master artisans ...",
  "specifications": { "Origin": "Kathmandu, Nepal" },
  "colors": [{ "name": "Full Moon Bronze Patina", "hex": "#A87C4F" }],
  "sizes": ["Complete 7-Bowl Set (4–9 inch)"],
  "stockStatus": "in_stock",
  "stockCount": 5,
  "isBestseller": true,
  "isNewArrival": false,
  "collectionSlugs": ["chakra-set", "full-moon-bowl"]
}
```

`etsyListingId`, `etsyUrl`, `originalPrice`, `originalPriceNpr` are omitted when null. `image` is `""` when there are no images. `stockStatus` is `in_stock | low_stock | out_of_stock`.

## Catalog

### `GET /products` → 200

Query: `category`, `collection`, `search`, `minPrice`, `maxPrice` (USD, inclusive), `minRating`, `inStockOnly` (`true|1`), `sort` (`featured|newest|bestseller|price_asc|price_desc|rating`), `ids` (comma-separated, returned in requested order), `limit` (1–100, default 100).

- `category`: ignored when `all`; else slug equals OR category name contains OR a collection slug equals (case-insensitive).
- `inStockOnly` excludes `low_stock`.
- `total` counts matches before `limit`.

```json
{ "products": [ /* Product */ ], "total": 41, "source": "LARAVEL_API" }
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

### `GET /categories` → 200, `GET /categories/{slug}` → 200 | 404

```json
{
  "categories": [
    { "id": "all", "name": "All Offerings", "slug": "all" },
    { "id": "chakra-set", "name": "Chakra Sets", "slug": "chakra-set", "description": "..." }
  ],
  "source": "LARAVEL_API"
}
```

Single: `{"category": {...}, "source": ...}`; 404 `{"category": null, "message": "Category not found.", "source": ...}`. `/categories/all` works. `description` omitted when empty.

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

## Store

### `GET /bootstrap` → 200

Cached 60 s per detected country; invalidated when store settings, team members, production partners, shipping zones or methods are saved/deleted. `detectedCountry` comes only from the `CF-IPCountry` header (else `null`); `suggested` is `NPR` for `NP`, otherwise `USD`.

```json
{
  "store": {
    "brandName": "Krisal Handicraft",
    "etsyShopName": "FullMoonChakra",
    "tagline": "Handmade in the Himalayas, Made for Your Peace",
    "location": "Kathmandu, Bagmati Province, Nepal",
    "currency": "USD",
    "etsyUrl": "https://fullmoonchakra.etsy.com",
    "etsyShopUrl": "https://www.etsy.com/shop/FullMoonChakra?etsrc=sdt",
    "metrics": { "rating": 4.5, "reviewCount": 12, "salesCount": 27, "admirersCount": 43, "onEtsySince": "2026", "tenureLabel": "10 months on Etsy", "totalListingsCount": 139 },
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
    "contact": { "location": "...", "email": "support@krisalhandicraft.com", "etsyShopUrl": "...", "socialLinks": { "instagram": "...", "facebook": "..." } }
  },
  "currency": { "base": "USD", "usdToNprRate": 135, "detectedCountry": "NP", "suggested": "NPR" },
  "shippingMethods": [
    { "id": "standard", "name": "Standard Worldwide Courier", "deliveryTime": "5–9 Business Days", "price": 15, "freeThreshold": 100, "priceNpr": 2025, "freeThresholdNpr": 13500 }
  ],
  "paymentMethods": [
    { "id": "cod", "name": "Cash on Delivery (Kathmandu Valley)", "description": "Pay in person after inspecting your handcrafted instrument upon arrival." },
    { "id": "fonepay", "name": "Bank Wire / Fonepay QR Transfer", "description": "Direct settlement via Nepal QR, eSewa, Khalti, or SWIFT transfer." },
    { "id": "card", "name": "International Card Payment", "description": "Pay securely by card." }
  ],
  "source": "LARAVEL_API"
}
```

### `GET /shipping/methods?country=Nepal` → 200 | 422

`country` is a name or ISO-2 code; unknown → 422 on `country`. Country zone, else the worldwide zone. `freeThreshold`/`freeThresholdNpr` omitted when the method has none.

```json
{ "methods": [ { "id": "standard", "name": "...", "deliveryTime": "5–9 Business Days", "price": 15, "freeThreshold": 100, "priceNpr": 2025, "freeThresholdNpr": 13500 } ], "source": "LARAVEL_API" }
```

### `POST /newsletter/subscribe` → 201 | 200 | 422

```json
{ "email": "a@b.com", "source": "home" }
```

`source` is `home|footer` (default `home`). 201 for a new subscriber, 200 if it already existed (re-subscribes). Body both times:

```json
{ "subscribed": true, "message": "Thank you for subscribing to Krisal Handicraft updates.", "source": "LARAVEL_API" }
```

## Cart and checkout

### `POST /cart/quote` → 200 | 422

Stateless; the cart lives in the browser. 422 only for a malformed body (`items` 1–50, `quantity` integer 1–99).

```json
{
  "items": [
    { "lineId": "4491026831_full moon bronze patina_complete 7-bowl set (4–9 inch)", "productId": "4491026831",
      "color": "Full Moon Bronze Patina", "size": "Complete 7-Bowl Set (4–9 inch)", "quantity": 1, "addedAt": 1763400000000 }
  ],
  "couponCode": "KRISAL10",
  "deliveryMethod": "standard",
  "country": "Nepal"
}
```

```json
{
  "items": [
    {
      "lineId": "4491026831_full moon bronze patina_complete 7-bowl set (4–9 inch)",
      "productId": "4491026831",
      "color": "Full Moon Bronze Patina",
      "size": "Complete 7-Bowl Set (4–9 inch)",
      "quantity": 1,
      "addedAt": 1763400000000,
      "product": { /* Product */ },
      "price": 902.99,
      "priceNpr": 121904,
      "lineTotal": 902.99,
      "lineTotalNpr": 121904
    }
  ],
  "totals": {
    "subtotal": 902.99, "shipping": 0, "estimatedTax": 0, "discount": 90.3, "total": 812.69,
    "shippingMethod": { "id": "standard", "name": "Standard Worldwide Courier", "deliveryTime": "5–9 Business Days", "price": 15, "freeThreshold": 100 }
  },
  "totalsNpr": { "subtotal": 121904, "shipping": 0, "estimatedTax": 0, "discount": 12190, "total": 109714 },
  "coupon": { "code": "KRISAL10", "type": "percent", "value": 10, "label": "KRISAL10 (10% Off)" },
  "couponError": null,
  "issues": [],
  "source": "LARAVEL_API"
}
```

- Missing/inactive products are dropped from `items` and reported in `issues`; other problem lines stay in `items` and are also reported.
- Issue shape: `{ "lineId", "productId", "code": "unavailable|out_of_stock|insufficient_stock|invalid_color|invalid_size", "message", "available": number|null }`.
- Invalid/expired/ineligible coupon: `coupon: null`, `discount: 0`, `couponError: "Invalid or expired coupon code."` (or the minimum-order message), still 200.
- Free shipping and coupon eligibility are decided in USD. `totalsNpr.shipping` is 0 whenever USD shipping is 0.

### `POST /orders` → 201 | 200 (idempotent replay) | 409 | 422 | 429

Optional header `Idempotency-Key` (≤ 100 chars). Client totals, prices and card fields are ignored and never stored.

```json
{
  "items": [ { "productId": "4491026831", "color": "Full Moon Bronze Patina", "size": "Complete 7-Bowl Set (4–9 inch)", "quantity": 1 } ],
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

Validation (422, dot keys): `shippingAddress.fullName` 2–80, `.email` email ≤190, `.phone` 7–18, `.address` ≥5, `.city`/`.province`/`.postalCode` ≥2, `.country` known name or ISO-2, `.orderNotes` ≤400; `deliveryMethod` available for that country; `paymentMethod` `cod|fonepay|card`; `currency` `USD|NPR`; when `useShippingForBilling` is false, `billingAddress.fullName` ≥2, `.address` ≥5, `.city` ≥2 are required. An invalid coupon is a 422 on `couponCode`.

201 body (also returned by an idempotent replay with 200 and by `GET /orders/{reference}`):

```json
{
  "success": true,
  "order": {
    "orderReference": "KRISAL-2026-00001",
    "createdAt": "2026-11-20T10:15:30+00:00",
    "items": [ /* quote item objects, lineId = "{productId}_{color|default}_{size|standard}" lowercased, addedAt = 0 */ ],
    "totals": { "subtotal": 902.99, "shipping": 0, "estimatedTax": 0, "discount": 90.3, "total": 812.69,
                "shippingMethod": { "id": "standard", "name": "Standard Worldwide Courier", "deliveryTime": "5–9 Business Days", "price": 15, "freeThreshold": 100 } },
    "totalsNpr": { "subtotal": 121904, "shipping": 0, "estimatedTax": 0, "discount": 12190, "total": 109714 },
    "currency": "NPR",
    "exchangeRate": 135,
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
  "issues": [ { "lineId": "4491026831_full moon bronze patina_standard", "productId": "4491026831", "code": "insufficient_stock", "message": "Only 5 left in stock.", "available": 5 } ],
  "source": "LARAVEL_API"
}
```

`code` is `insufficient_stock` (also for out-of-stock), `unavailable` or `invalid_option`.

### `GET /orders/{reference}?email=...` → 200 | 404

Same `{success, order, source}` body when the customer email matches (case-insensitive). Unknown reference, missing or wrong email all return:

```json
{ "message": "Order not found.", "source": "LARAVEL_API" }
```
