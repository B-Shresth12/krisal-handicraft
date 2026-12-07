<?php

namespace App\Rules;

use App\Support\ClientCountry;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A country name or ISO-2 code present in config/countries.php.
 */
class KnownCountry implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ClientCountry::isoCode($value) === null) {
            $fail('The selected country is not recognised.');
        }
    }
}
