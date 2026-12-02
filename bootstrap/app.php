<?php

use App\Http\Middleware\ApiCacheHeaders;
use App\Support\ApiErrorRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every API route is throttled through the named "api" limiter.
        $middleware->throttleApi('api');
        $middleware->api(append: [ApiCacheHeaders::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // One renderer keeps the error contract identical for every endpoint.
        $exceptions->render(
            fn (Throwable $exception, Request $request) => ApiErrorRenderer::render($exception, $request),
        );
    })->create();
