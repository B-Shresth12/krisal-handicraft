<?php

namespace App\Filament\Resources\Coupons\Schemas;

use App\Enums\CouponType;
use App\Enums\Currency;
use App\Filament\Support\MoneyFields;
use App\Services\CurrencyConverter;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class CouponForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Coupon')
                            ->description('Codes are stored uppercase and matched case-insensitively at checkout.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('code')
                                    ->required()
                                    ->maxLength(50)
                                    ->unique(ignoreRecord: true)
                                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state)
                                        ? strtoupper(trim($state))
                                        : null)
                                    ->placeholder('KRISAL10'),
                                Textarea::make('description')
                                    ->rows(2)
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                Select::make('type')
                                    ->options(CouponType::class)
                                    ->default(CouponType::Percent->value)
                                    ->required()
                                    ->live(),
                                TextInput::make('value')
                                    ->label(fn (Get $get): string => self::isFixed($get)
                                        ? 'Discount amount (USD)'
                                        : 'Discount percentage')
                                    ->prefix(fn (Get $get): ?string => self::isFixed($get)
                                        ? Currency::Usd->symbol()
                                        : null)
                                    ->suffix(fn (Get $get): ?string => self::isFixed($get) ? null : '%')
                                    ->numeric()
                                    ->step(fn (Get $get): float => self::isFixed($get) ? 0.01 : 1)
                                    ->minValue(0.01)
                                    ->maxValue(fn (Get $get): ?float => self::isFixed($get) ? null : 100)
                                    ->required(),
                                TextInput::make('value_npr')
                                    ->label('Discount amount (NPR override)')
                                    ->prefix(Currency::Npr->symbol())
                                    ->integer()
                                    ->step(1)
                                    ->minValue(1)
                                    ->visible(fn (Get $get): bool => self::isFixed($get))
                                    ->placeholder(fn (Get $get): ?string => filled($get('value'))
                                        ? number_format((int) app(CurrencyConverter::class)->usdToNpr($get('value')))
                                        : null)
                                    ->helperText(fn (): string => 'Whole rupees. Leave blank to convert automatically at 1 USD = '
                                        .app(CurrencyConverter::class)->formattedRate().' NPR.'),
                                ...MoneyFields::make('min_subtotal', 'Minimum subtotal'),
                            ]),
                        Grid::make(1)
                            ->columnSpan(1)
                            ->schema([
                                Section::make('Availability')
                                    ->schema([
                                        Toggle::make('is_active')
                                            ->label('Active')
                                            ->default(true),
                                        DatePicker::make('starts_at')
                                            ->label('Starts on')
                                            ->native(false),
                                        DatePicker::make('expires_at')
                                            ->label('Expires on')
                                            ->native(false)
                                            ->afterOrEqual('starts_at'),
                                    ]),
                                Section::make('Usage')
                                    ->schema([
                                        TextInput::make('max_uses')
                                            ->label('Maximum uses')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->helperText('Leave blank for unlimited redemptions.'),
                                        TextInput::make('max_uses_per_email')
                                            ->label('Maximum uses per email')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1),
                                        // Counted by checkout; never written from this form so a save
                                        // cannot overwrite redemptions made while the page was open.
                                        TextInput::make('used_count')
                                            ->label('Times used')
                                            ->disabled()
                                            ->dehydrated(false)
                                            ->hiddenOn('create'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    private static function isFixed(Get $get): bool
    {
        $type = $get('type');

        if ($type instanceof CouponType) {
            return $type === CouponType::Fixed;
        }

        return $type === CouponType::Fixed->value;
    }
}
