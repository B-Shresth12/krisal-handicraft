<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Who owns a cart or wishlist: the Bearer customer when a valid token is
 * sent, otherwise the guest identified by X-Guest-Token. The guest token
 * is an identifier, not authentication.
 */
final class Requester
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    private function __construct(
        public readonly ?Customer $customer,
        public readonly ?string $guestToken,
    ) {}

    /**
     * @param  bool  $required  Fail with 422 when neither identity is present.
     */
    public static function fromRequest(Request $request, bool $required = true): self
    {
        $customer = $request->user('customer');
        $guestToken = self::guestToken($request);

        if ($customer === null && $guestToken === null && $required) {
            throw new HttpResponseException(ApiResponse::error(
                'X-Guest-Token header is required.',
                422,
                ['code' => 'guest_token_required'],
            ));
        }

        return new self($customer instanceof Customer ? $customer : null, $guestToken);
    }

    /**
     * The validated, lower-cased guest token, or null when the header is absent.
     */
    public static function guestToken(Request $request): ?string
    {
        $token = $request->header('X-Guest-Token');

        if ($token === null || $token === '') {
            return null;
        }

        if (! preg_match(self::UUID_V4, $token)) {
            throw ValidationException::withMessages([
                'X-Guest-Token' => 'The X-Guest-Token header must be a UUID v4.',
            ]);
        }

        return strtolower($token);
    }

    /**
     * The guest token, required (for merge endpoints).
     */
    public static function requireGuestToken(Request $request): string
    {
        return self::guestToken($request) ?? throw new HttpResponseException(ApiResponse::error(
            'X-Guest-Token header is required.',
            422,
            ['code' => 'guest_token_required'],
        ));
    }
}
