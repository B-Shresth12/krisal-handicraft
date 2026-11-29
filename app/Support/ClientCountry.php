<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Reads the visitor country from the CDN header without calling any third
 * party. Unknown, blank and reserved values are treated as "not detected".
 */
final class ClientCountry
{
    public static function fromRequest(Request $request): ?string
    {
        $value = $request->header('CF-IPCountry');

        return self::normalise($value);
    }

    public static function normalise(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtoupper(trim($value));

        if ($value === '' || $value === 'XX' || ! preg_match('/^[A-Z]{2}$/', $value)) {
            return null;
        }

        return array_key_exists($value, config('countries', [])) ? $value : null;
    }
}
