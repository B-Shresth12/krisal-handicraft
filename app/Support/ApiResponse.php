<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

final class ApiResponse
{
    public const SOURCE = 'LARAVEL_API';

    /**
     * Wrap a successful payload with the shared API envelope.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function make(array $payload, int $status = 200): JsonResponse
    {
        return response()->json([...$payload, 'source' => self::SOURCE], $status);
    }

    /**
     * The `meta` block of paginated endpoints.
     *
     * @return array{currentPage: int, lastPage: int, perPage: int, total: int}
     */
    public static function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'currentPage' => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
            'perPage' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    /**
     * Build the standard error body used by every API error response.
     *
     * @param  array<string, mixed>  $extra
     */
    public static function error(string $message, int $status, array $extra = []): JsonResponse
    {
        return response()->json([
            'message' => $message,
            ...$extra,
            'source' => self::SOURCE,
        ], $status);
    }

    /**
     * Wrap a fully ordered payload (for example a null resource plus a
     * message) with the shared envelope, keeping the caller's key order.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function envelope(array $payload, int $status = 200): JsonResponse
    {
        return response()->json([...$payload, 'source' => self::SOURCE], $status);
    }
}
