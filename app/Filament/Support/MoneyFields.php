<?php

namespace App\Filament\Support;

use App\Enums\Currency;
use App\Rules\CompareAtPriceNprRule;
use App\Services\CurrencyConverter;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

class MoneyFields
{
    /**
     * Build a USD input and its optional whole-rupee NPR override side by side.
     *
     * @return array{0: TextInput, 1: TextInput}
     */
    public static function make(
        string $field,
        string $label,
        bool $required = false,
        ?string $compareTo = null,
    ): array {
        $nprField = "{$field}_npr";

        $usd = TextInput::make($field)
            ->label("{$label} (USD)")
            ->prefix(Currency::Usd->symbol())
            ->numeric()
            ->step(0.01)
            ->minValue(0)
            ->required($required)
            ->live(debounce: 500);

        $npr = TextInput::make($nprField)
            ->label("{$label} (NPR override)")
            ->prefix(Currency::Npr->symbol())
            ->integer()
            ->step(1)
            ->minValue(1)
            ->live(onBlur: true)
            ->placeholder(fn (Get $get): ?string => self::converted($get($field)) !== null
                ? number_format(self::converted($get($field)))
                : null)
            ->helperText(fn (Get $get): string => self::driftWarning($get($field), $get($nprField))
                ?? 'Whole rupees. Leave blank to convert automatically at 1 USD = '
                    .app(CurrencyConverter::class)->formattedRate().' NPR.');

        if ($compareTo === null) {
            return [$usd, $npr];
        }

        $usd->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $compareTo): void {
            if (blank($value) || blank($get($compareTo))) {
                return;
            }

            if ((float) $value <= (float) $get($compareTo)) {
                $fail('The compare-at price must be greater than the price.');
            }
        });

        $npr->rule(fn (Get $get): CompareAtPriceNprRule => new CompareAtPriceNprRule(
            priceUsd: fn (): mixed => $get($compareTo),
            priceNpr: fn (): mixed => $get("{$compareTo}_npr"),
            compareAtUsd: fn (): mixed => $get($field),
        ));

        return [$usd, $npr];
    }

    /**
     * USD × rate for a valid, non-negative amount; null while the input is blank or invalid.
     */
    private static function converted(mixed $usd): ?int
    {
        return is_numeric($usd) && (float) $usd >= 0
            ? app(CurrencyConverter::class)->usdToNpr($usd)
            : null;
    }

    /**
     * A warning when the NPR override is more than 5% away from USD × rate (KH-23).
     */
    public static function driftWarning(mixed $usd, mixed $npr): ?string
    {
        $converted = self::converted($usd);

        if (! $converted || ! is_numeric($npr)) {
            return null;
        }

        $drift = ((float) $npr - $converted) / $converted;

        return abs($drift) > 0.05
            ? sprintf('Warning: this override is %+.0f%% away from Rs %s at the current rate. Leave blank to follow the USD price.', $drift * 100, number_format($converted))
            : null;
    }
}
