<?php

namespace App\Support;

use App\Enums\Currency;
use App\Http\Middleware\ApiCacheHeaders;
use Illuminate\Http\Request;

/**
 * The currency every storefront price is sent in: NPR for visitors in Nepal,
 * USD for everyone else. Decided once per request from the client IP
 * (ClientCountry); responses never carry the other region's amount.
 */
final class ClientCurrency
{
    private const COUNTRY = 'client.country';

    public static function current(): Currency
    {
        return self::for(request());
    }

    public static function for(Request $request): Currency
    {
        return self::country($request) === 'NP' ? Currency::Npr : Currency::Usd;
    }

    /** The visitor's ISO-2 country (or null), looked up once per request. */
    public static function country(Request $request): ?string
    {
        if (! $request->attributes->has(self::COUNTRY)) {
            $request->attributes->set(self::COUNTRY, ClientCountry::fromRequest($request));

            // A GeoIP-derived answer depends on the client IP, which no Vary header can express.
            if (! ClientCountry::fromCdn($request)) {
                $request->attributes->set(ApiCacheHeaders::PER_VISITOR, true);
            }
        }

        return $request->attributes->get(self::COUNTRY);
    }

    /** True once the response depends on the visitor's country. */
    public static function resolved(Request $request): bool
    {
        return $request->attributes->has(self::COUNTRY);
    }
}
