# Frontend integration (krisal-handicraft-frontend)

How to swap the React app's mock services for the Laravel API. Contracts: `docs/api.md`. Example requests: `docs/api-examples.http`.

## Setup

- Add `VITE_API_URL=http://localhost:8000/api/v1` and a tiny `apiFetch(path, init)` helper that sets `Accept: application/json`, `Content-Type: application/json`, and throws on non-2xx with the parsed `{message, errors?, code?, issues?}` body.
- Backend: set `FRONTEND_URLS` (comma separated) to the app's origins for CORS.
- Widen every `source: 'DEMO_STORE'` type in `src/services/*.ts` to `source: 'DEMO_STORE' | 'LARAVEL_API'` (or just `'LARAVEL_API'` once the mocks are deleted).

## Service mapping

| Frontend | Endpoint | Change |
|---|---|---|
| `productService.getProducts(filters)` | `GET /products` | Serialize `ProductFiltersState` to the same-named query params (`category`, `collection`, `search`, `minPrice`, `maxPrice`, `minRating`, `inStockOnly`, `sort`). Body already `{products, total, source}`. |
| `productService.getProductById(idOrSlug)` | `GET /products/{idOrSlug}` | On 404 the body is `{product: null, message}`; return it instead of throwing. |
| `productService.getFeaturedProducts(limit)` | `GET /products/featured?limit=` | Drop the client-side slicing. |
| `productService.getBestsellers(limit)` | `GET /products/bestsellers?limit=` | Same. |
| `productService.getNewArrivals(limit)` | `GET /products/new-arrivals?limit=` | Same. |
| `productService.getRelatedProducts(id, limit)` | `GET /products/{id}/related?limit=` | Same. |
| `categoryService.getCategories()` | `GET /categories` | `all` is already first; delete `MOCK_CATEGORIES`. |
| `categoryService.getCategoryBySlug(slug)` | `GET /categories/{slug}` | 404 body is `{category: null}`. |
| `categoryService.getCollections()` | `GET /collections` (`?featured=1` for homepage cards) | |
| `categoryService.getCollectionBySlug(slug)` | `GET /collections/{slug}` | 404 body is `{collection: null}`. |
| Homepage reviews | `GET /reviews?featured=1&limit=3` | |
| Store content, `SHIPPING_METHODS`, `PAYMENT_METHODS` constants | `GET /bootstrap` | Load once at app start (context); replace the hard-coded maps in `orderService.ts`. |
| Checkout country change | `GET /shipping/methods?country=` | Country-specific options. |
| Newsletter forms | `POST /newsletter/subscribe` | `source: 'home' \| 'footer'`. |
| `CartContext` `enrichedItems`, `subtotal`, `pricingSummary` | `POST /cart/quote` | See "Cart" below. |
| `orderService.submitOrder(payload)` / `createOrder` | `POST /orders` | See "Checkout" below. |
| Order receipt page reload | `GET /orders/{reference}?email=` | Rebuild the receipt from `order`. |
| `WishlistContext.wishlistProducts` | `GET /products?ids=a,b,c` | Returned in the requested order; unknown ids are skipped. |

## Currency

- `CurrencyContext` should stop calling third-party geo-IP services: read `currency.detectedCountry` / `currency.suggested` from `/bootstrap` (from Cloudflare's `CF-IPCountry`) and `currency.usdToNprRate` for any leftover display maths.
- Do not convert prices client-side. Show `priceNpr`, `originalPriceNpr`, `lineTotalNpr`, `totalsNpr.*` and `shippingMethods[].priceNpr` when NPR is selected; they include admin NPR overrides that a client-side multiply would get wrong.

## Cart

The cart stays in `localStorage` exactly as today (`CartLine[]` with `lineId`, `productId`, `color`, `size`, `quantity`, `addedAt`). Whenever the lines, coupon, delivery method or country change, `POST /cart/quote` with `{items: cartLines, couponCode, deliveryMethod, country}` and render the response:

- `items` are `EnrichedCartItem`s (`lineId`/`addedAt` echoed). Lines whose product vanished are dropped; remove them from `localStorage` using `issues[].lineId`.
- `issues` explains stock/option problems per `lineId` (`available` is the max quantity for `insufficient_stock`).
- `totals` / `totalsNpr` replace `pricingSummary`; `coupon` / `couponError` drive the coupon field (an invalid code is still a 200).

## Checkout

- Send `POST /orders` with `items` (no prices), `couponCode`, `deliveryMethod`, `paymentMethod`, `currency` (the display currency), `shippingAddress` (flattened Zod `checkoutSchema` fields), `useShippingForBilling`, `billingAddress`. Never send card numbers.
- Generate one `Idempotency-Key` (`crypto.randomUUID()`) per checkout attempt and reuse it on retries; a replay returns 200 with the original order.
- 422: map `errors` keys (`shippingAddress.email`, `couponCode`, ...) to form fields. 409: show `issues` and send the user back to the cart.
- On 201 clear the `localStorage` cart and show `order` (same shape as `GET /orders/{reference}`).
