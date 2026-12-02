<?php

namespace App\Support;

use App\Exceptions\ApiConflictException;
use App\Exceptions\InsufficientStockException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Converts every exception raised under /api into the public error contract.
 * Stack traces, SQL and other internals are never exposed, even in local.
 */
final class ApiErrorRenderer
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        // A ready-made response (thrown by services for contract-specific bodies).
        if ($exception instanceof HttpResponseException) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            return ApiResponse::error(
                $exception->getMessage() ?: 'The given data was invalid.',
                422,
                ['errors' => $exception->errors()],
            );
        }

        if ($exception instanceof ApiConflictException) {
            return ApiResponse::envelope(array_filter([
                'message' => $exception->getMessage(),
                'code' => $exception->conflictCode,
                'issues' => $exception->issues,
            ], fn (mixed $value): bool => $value !== []), 409);
        }

        // Safety net: the stock guard in StockService refused a write that
        // validation should have caught (e.g. a concurrent admin edit).
        if ($exception instanceof InsufficientStockException) {
            return ApiResponse::envelope(['message' => 'Some items are no longer available in the requested quantity.', 'code' => 'insufficient_stock'], 409);
        }

        if ($exception instanceof AuthenticationException) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        if ($exception instanceof ModelNotFoundException || $exception instanceof NotFoundHttpException) {
            return ApiResponse::error('Resource not found.', 404);
        }

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $message = $status === 429
                ? 'Too many requests. Please try again later.'
                : ($exception->getMessage() ?: (Response::$statusTexts[$status] ?? 'Request failed.'));

            $response = ApiResponse::error($message, $status);

            foreach ($exception->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }

            return $response;
        }

        report($exception);

        return ApiResponse::error('Something went wrong. Please try again later.', 500);
    }
}
