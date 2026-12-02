<?php

namespace App\Filament\Resources\ShippingZones\Schemas;

use App\Filament\Support\MoneyFields;
use App\Models\ShippingZone;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ShippingZoneForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Zone')
                            ->description('Choose the countries this zone covers, or make it worldwide.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Worldwide'),
                                Toggle::make('is_worldwide')
                                    ->label('Worldwide')
                                    ->live()
                                    ->rule(fn (Get $get, ?ShippingZone $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                        if (! $value || ! $get('is_active')) {
                                            return;
                                        }

                                        if (self::anotherActiveWorldwideZoneExists($record)) {
                                            $fail('Only one active worldwide zone is allowed.');
                                        }
                                    })
                                    ->helperText('Worldwide zones apply when no country-specific zone matches.'),
                                Select::make('countries')
                                    ->label('Countries')
                                    ->multiple()
                                    ->searchable()
                                    ->options(config('countries'))
                                    ->visible(fn (Get $get): bool => ! $get('is_worldwide'))
                                    ->required(fn (Get $get): bool => ! $get('is_worldwide'))
                                    ->columnSpanFull()
                                    ->helperText('Pick every country this zone ships to.'),
                            ]),
                        Section::make('Visibility')
                            ->description('Inactive zones stay in the admin but are ignored at checkout.')
                            ->columnSpan(1)
                            ->schema([
                                Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true)
                                    ->rule(fn (Get $get, ?ShippingZone $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                        if (! $value || ! $get('is_worldwide')) {
                                            return;
                                        }

                                        if (self::anotherActiveWorldwideZoneExists($record)) {
                                            $fail('Only one active worldwide zone is allowed.');
                                        }
                                    }),
                            ]),
                        Section::make('Shipping methods')
                            ->description('Each method has a USD price and an optional whole-rupee NPR override.')
                            ->columnSpanFull()
                            ->schema([
                                Repeater::make('methods')
                                    ->relationship()
                                    ->orderColumn('sort_order')
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->addActionLabel('Add shipping method')
                                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                    ->schema([
                                        TextInput::make('code')
                                            ->required()
                                            ->maxLength(50)
                                            ->distinct()
                                            ->placeholder('standard'),
                                        TextInput::make('name')
                                            ->required()
                                            ->maxLength(255)
                                            ->placeholder('Standard Worldwide Courier'),
                                        TextInput::make('delivery_time')
                                            ->label('Delivery estimate')
                                            ->maxLength(255)
                                            ->placeholder('5–9 business days'),
                                        ...MoneyFields::make('price', 'Price', required: true),
                                        ...MoneyFields::make('free_threshold', 'Free shipping threshold'),
                                        Toggle::make('is_active')
                                            ->label('Active')
                                            ->default(true),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * A single active worldwide zone acts as the checkout fallback.
     */
    private static function anotherActiveWorldwideZoneExists(?ShippingZone $record): bool
    {
        return ShippingZone::query()
            ->where('is_worldwide', true)
            ->where('is_active', true)
            ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
            ->exists();
    }
}
