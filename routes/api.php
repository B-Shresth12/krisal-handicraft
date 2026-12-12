<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BootstrapController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\CustomerOrderController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\NewsletterController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductReviewController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\WishlistController;
use App\Http\Middleware\EnsureCustomerEmailVerified;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Storefront API (prefix: /api/v1)
|--------------------------------------------------------------------------
|
| The routes in this file are registered with the "api/v1" prefix in
| bootstrap/app.php. Static product paths must stay above the dynamic
| {idOrSlug} route so they are not captured as a product identifier.
|
*/

Route::get('/bootstrap', BootstrapController::class);
Route::get('/health', [MetaController::class, 'health']);
Route::get('/currency', [MetaController::class, 'currency']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/featured', [ProductController::class, 'featured']);
Route::get('/products/bestsellers', [ProductController::class, 'bestsellers']);
Route::get('/products/new-arrivals', [ProductController::class, 'newArrivals']);
Route::get('/products/{idOrSlug}', [ProductController::class, 'show']);
Route::get('/products/{idOrSlug}/related', [ProductController::class, 'related']);
Route::get('/products/{idOrSlug}/reviews', [ProductReviewController::class, 'index']);

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{slug}', [CategoryController::class, 'show']);

Route::get('/collections', [CollectionController::class, 'index']);
Route::get('/collections/{slug}', [CollectionController::class, 'show']);

Route::get('/reviews', [ReviewController::class, 'index']);

Route::get('/pages/{slug}', [PageController::class, 'show']);

Route::post('/newsletter/subscribe', [NewsletterController::class, 'store'])
    ->middleware('throttle:newsletter');
Route::post('/newsletter/unsubscribe', [NewsletterController::class, 'destroy'])
    ->middleware('throttle:newsletter');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact');

Route::post('/cart/quote', [CartController::class, 'quote']);

Route::post('/orders', [OrderController::class, 'store'])
    ->middleware('throttle:checkout');
Route::get('/orders/{reference}', [OrderController::class, 'show'])
    ->middleware('throttle:order-lookup');

/*
| Customer accounts (Sanctum bearer tokens on the "customer" guard).
*/
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

Route::middleware('auth:customer')->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/email/send-code', [AuthController::class, 'sendCode'])->middleware('throttle:email-code');
    Route::post('/auth/email/verify', [AuthController::class, 'verify']);

    Route::get('/me', [ProfileController::class, 'show']);
    Route::patch('/me', [ProfileController::class, 'update']);
    Route::put('/me/password', [ProfileController::class, 'password']);

    Route::get('/me/addresses', [AddressController::class, 'index']);
    Route::post('/me/addresses', [AddressController::class, 'store']);
    Route::patch('/me/addresses/{id}', [AddressController::class, 'update']);
    Route::delete('/me/addresses/{id}', [AddressController::class, 'destroy']);
    Route::post('/me/addresses/{id}/default', [AddressController::class, 'makeDefault']);

    Route::get('/me/reviews', [ProductReviewController::class, 'mine']);
    Route::post('/products/{idOrSlug}/reviews', [ProductReviewController::class, 'store'])
        ->middleware([EnsureCustomerEmailVerified::class.':reviews', 'throttle:review-submit']);

    Route::middleware(EnsureCustomerEmailVerified::class.':orders')->group(function (): void {
        Route::get('/me/orders', [CustomerOrderController::class, 'index']);
        Route::get('/me/orders/{reference}', [CustomerOrderController::class, 'show']);
        Route::post('/me/orders/{reference}/cancel', [CustomerOrderController::class, 'cancel']);
    });
});

/*
| Server cart and wishlist: Bearer customer when present, else X-Guest-Token.
*/
Route::middleware('throttle:cart')->group(function (): void {
    Route::get('/cart', [CartController::class, 'show']);
    Route::delete('/cart', [CartController::class, 'clear']);
    Route::post('/cart/items', [CartController::class, 'addItem']);
    Route::patch('/cart/items', [CartController::class, 'updateItem']);
    Route::delete('/cart/items', [CartController::class, 'removeItem']);
    Route::put('/cart/coupon', [CartController::class, 'applyCoupon']);
    Route::delete('/cart/coupon', [CartController::class, 'removeCoupon']);
    Route::post('/cart/import', [CartController::class, 'import']);
    Route::post('/cart/merge', [CartController::class, 'merge'])->middleware('auth:customer');
});

Route::middleware('throttle:wishlist')->group(function (): void {
    Route::get('/wishlist', [WishlistController::class, 'show']);
    Route::delete('/wishlist', [WishlistController::class, 'clear']);
    Route::post('/wishlist/items', [WishlistController::class, 'add']);
    Route::delete('/wishlist/items/{productId}', [WishlistController::class, 'remove']);
    Route::post('/wishlist/sync', [WishlistController::class, 'sync']);
    Route::post('/wishlist/merge', [WishlistController::class, 'merge'])->middleware('auth:customer');
});
