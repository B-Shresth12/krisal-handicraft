<?php

namespace App\Services;

use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Support\Collection;

/**
 * Resolves the shipping zone and methods for a visitor. Country names and
 * ISO-2 codes are both accepted; an unknown country resolves to null so the
 * caller can decide between the worldwide fallback and a validation error.
 */
class ShippingResolver
{
    /**
     * @var Collection<int, ShippingZone>|null
     */
    private ?Collection $zones = null;

    /**
     * The ISO-2 code for a country name or code, or null when unknown.
     */
    public function isoCode(?string $country): ?string
    {
        if ($country === null) {
            return null;
        }

        $country = trim($country);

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

    /**
     * The active methods for a country (or the worldwide zone when the country
     * is unknown or omitted).
     *
     * @return Collection<int, ShippingMethod>
     */
    public function methods(?string $country = null): Collection
    {
        $iso = $country === null || trim($country) === '' ? null : $this->isoCode($country);

        return $this->methodsForIso($iso);
    }

    /**
     * @return Collection<int, ShippingMethod>
     */
    public function methodsForIso(?string $iso): Collection
    {
        $zone = $this->zoneForIso($iso);

        return $zone === null
            ? collect()
            : $zone->methods->values();
    }

    /**
     * The active methods of the worldwide fallback zone.
     *
     * @return Collection<int, ShippingMethod>
     */
    public function worldwideMethods(): Collection
    {
        return $this->methodsForIso(null);
    }

    /**
     * The requested method code inside the zone, falling back to the first
     * active method when the code is not available there.
     */
    public function method(?string $country, ?string $code): ?ShippingMethod
    {
        $methods = $this->methods($country);

        if ($methods->isEmpty()) {
            return null;
        }

        if ($code !== null) {
            $match = $methods->firstWhere('code', $code);

            if ($match !== null) {
                return $match;
            }
        }

        return $methods->first();
    }

    public function zoneForIso(?string $iso): ?ShippingZone
    {
        $zones = $this->zones();

        if ($iso !== null) {
            $zone = $zones->first(fn (ShippingZone $zone): bool => ! $zone->is_worldwide
                && in_array($iso, $zone->countries ?? [], true));

            if ($zone !== null) {
                return $zone;
            }
        }

        return $zones->firstWhere('is_worldwide', true);
    }

    /**
     * @return Collection<int, ShippingZone>
     */
    private function zones(): Collection
    {
        return $this->zones ??= ShippingZone::query()
            ->where('is_active', true)
            ->with(['methods' => fn ($methods) => $methods
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
