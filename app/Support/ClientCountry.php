<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Resolves the visitor country: Cloudflare's CF-IPCountry header when
 * present, otherwise a cached GeoIP lookup of the client IP (see
 * config/shop.php `geoip`). Unknown, blank, reserved and failed lookups
 * are treated as "not detected".
 */
final class ClientCountry
{
    private const LOOKUP_TTL_SECONDS = 86400;

    /** Failures are cached briefly so a down GeoIP service isn't hit on every request. */
    private const FAILURE_TTL_SECONDS = 600;

    public static function fromRequest(Request $request): ?string
    {
        if (self::fromCdn($request)) {
            return self::normalise($request->header('CF-IPCountry'));
        }

        return self::lookup($request->ip());
    }

    /** True when the country comes from the CDN header, so responses can vary on that header alone. */
    public static function fromCdn(Request $request): bool
    {
        return $request->headers->has('CF-IPCountry');
    }

    private static function lookup(?string $ip): ?string
    {
        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            $local = config('shop.geoip.local_country');

            return is_string($local) ? self::normalise($local) : null;
        }

        $url = (string) config('shop.geoip.url');

        if ($url === '') {
            return null;
        }

        $key = 'geoip:country:'.$ip;
        $cached = Cache::get($key);

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        try {
            $timeout = (float) config('shop.geoip.timeout', 1.5);
            $response = Http::acceptJson()->connectTimeout($timeout)->timeout($timeout)
                ->get(str_replace('{ip}', rawurlencode($ip), $url));
            $value = $response->successful() ? $response->json('country') : null;
            $country = is_string($value) ? self::normalise($value) : null;
        } catch (Throwable) {
            $country = null;
        }

        Cache::put($key, $country ?? '', $country === null ? self::FAILURE_TTL_SECONDS : self::LOOKUP_TTL_SECONDS);

        return $country;
    }

    /**
     * The ISO-2 code for a country name or code from config/countries.php, or null when unknown.
     */
    public static function isoCode(?string $country): ?string
    {
        $country = trim((string) $country);

        if ($country === '') {
            return null;
        }

        $countries = config('countries', []);
        $upper = strtoupper($country);

        if (strlen($upper) === 2 && array_key_exists($upper, $countries)) {
            return $upper;
        }

        foreach ($countries as $code => $name) {
            if (mb_strtolower($name) === mb_strtolower($country)) {
                return $code;
            }
        }

        return null;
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
