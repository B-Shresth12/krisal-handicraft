<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 403 for customers whose email is not verified. Use after auth:customer.
 */
class EnsureCustomerEmailVerified
{
    private const MESSAGES = [
        'orders' => 'Please verify your email to view your orders.',
        'reviews' => 'Please verify your email to write a review.',
    ];

    public function handle(Request $request, Closure $next, string $purpose = 'orders'): Response
    {
        if ($request->user('customer')?->email_verified_at === null) {
            return ApiResponse::error(self::MESSAGES[$purpose] ?? self::MESSAGES['orders'], 403, ['code' => 'email_unverified']);
        }

        return $next($request);
    }
}
