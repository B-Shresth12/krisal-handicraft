<?php

namespace App\Rules;

use App\Services\CurrencyConverter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Compares the effective NPR compare-at amount with the effective NPR price.
 *
 * The rule is marked implicit so it still runs when the compare-at NPR input is
 * blank. That is the case the store actually needs to catch: an admin enters a
 * price NPR override, a USD compare-at price that is lower once converted, and
 * leaves the compare-at NPR override empty.
 */
class CompareAtPriceNprRule implements ValidationRule
{
    public bool $implicit = true;

    /**
     * @param  Closure(): mixed  $priceUsd
     * @param  Closure(): mixed  $priceNpr
     * @param  Closure(): mixed  $compareAtUsd
     */
    public function __construct(
        private readonly Closure $priceUsd,
        private readonly Closure $priceNpr,
        private readonly Closure $compareAtUsd,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Without any NPR override both amounts are converted from USD, and the
        // USD compare-at rule already reports that case on the USD field.
        if (blank($value) && blank(($this->priceNpr)())) {
            return;
        }

        $converter = app(CurrencyConverter::class);

        $priceNpr = filled(($this->priceNpr)())
            ? (float) ($this->priceNpr)()
            : $converter->usdToNpr(($this->priceUsd)());

        $compareAtUsd = ($this->compareAtUsd)();

        $compareAtNpr = filled($value)
            ? (float) $value
            : (blank($compareAtUsd) ? null : $converter->usdToNpr($compareAtUsd));

        // No compare-at amount was entered at all.
        if ($priceNpr === null || $compareAtNpr === null) {
            return;
        }

        if ($compareAtNpr <= $priceNpr) {
            $fail('The compare-at price in NPR must be greater than the price in NPR.');
        }
    }
}
