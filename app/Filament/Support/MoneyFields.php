<?php

namespace App\Filament\Support;

use App\Enums\Currency;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

class MoneyFields
{
    /**
     * A USD input and its whole-rupee NPR input side by side. Both amounts are
     * entered by the admin; nothing is converted. An optional pair is all or
     * nothing: filling one side makes the other required.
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
        $name = mb_strtolower($label);

        $usd = TextInput::make($field)
            ->label("{$label} (USD)")
            ->prefix(Currency::Usd->symbol())
            ->numeric()
            ->step(0.01)
            ->minValue(0)
            ->required(fn (Get $get): bool => $required || filled($get($nprField)))
            ->validationMessages(['required' => "Please enter the {$name} in USD."])
            ->live(onBlur: true);

        $npr = TextInput::make($nprField)
            ->label("{$label} (NPR)")
            ->prefix(Currency::Npr->symbol())
            ->integer()
            ->step(1)
            ->minValue(1)
            ->required(fn (Get $get): bool => $required || filled($get($field)))
            ->validationMessages(['required' => "Please enter the {$name} in NPR."])
            ->helperText('Whole rupees.')
            ->live(onBlur: true);

        if ($compareTo === null) {
            return [$usd, $npr];
        }

        $usd->rule(self::greaterThan($compareTo, 'The compare-at price must be greater than the price.'));
        $npr->rule(self::greaterThan("{$compareTo}_npr", 'The compare-at price in NPR must be greater than the price in NPR.'));

        return [$usd, $npr];
    }

    private static function greaterThan(string $otherField, string $message): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $otherField, $message): void {
            if (blank($value) || blank($get($otherField))) {
                return;
            }

            if ((float) $value <= (float) $get($otherField)) {
                $fail($message);
            }
        };
    }
}
