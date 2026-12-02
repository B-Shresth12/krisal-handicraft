<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Low Stock Threshold
    |--------------------------------------------------------------------------
    |
    | A product is considered low stock when its stock quantity is greater
    | than zero but less than or equal to this value. The catalog seed data
    | is calibrated to a threshold of two so the computed statuses match
    | the original storefront data.
    |
    */

    'low_stock_threshold' => (int) env('LOW_STOCK_THRESHOLD', 2),

    // Storefront base URL for redirects and emailed links.
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // When true, only customers with a non-cancelled order containing the
    // product may review it.
    // Hard cap on GET /products rows when neither limit nor page/perPage is
    // given (the storefront historically fetched the whole catalog).
    'max_products_per_request' => (int) env('SHOP_MAX_PRODUCTS_PER_REQUEST', 1000),

    'reviews_require_purchase' => (bool) env('REVIEWS_REQUIRE_PURCHASE', false),

];
