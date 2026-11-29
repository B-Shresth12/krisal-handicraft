<?php

use App\Http\Controllers\Api\ProductController;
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

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/featured', [ProductController::class, 'featured']);
Route::get('/products/bestsellers', [ProductController::class, 'bestsellers']);
Route::get('/products/new-arrivals', [ProductController::class, 'newArrivals']);
Route::get('/products/{idOrSlug}', [ProductController::class, 'show']);
Route::get('/products/{idOrSlug}/related', [ProductController::class, 'related']);
