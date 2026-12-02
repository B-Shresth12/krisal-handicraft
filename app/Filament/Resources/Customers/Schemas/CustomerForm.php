<?php

namespace App\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Customer')
                            ->description('Contact details used for order notifications and delivery.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedUser)
                                    ->placeholder('Full name'),
                                TextInput::make('email')
                                    ->email()
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon(Heroicon::OutlinedEnvelope)
                                    ->helperText('Guest orders with this email attach to this customer.')
                                    ->placeholder('name@example.com'),
                                TextInput::make('phone')
                                    ->tel()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedPhone)
                                    ->placeholder('+977 98XXXXXXXX'),
                                Select::make('country')
                                    ->options(config('countries'))
                                    ->searchable()
                                    ->prefixIcon(Heroicon::OutlinedGlobeAlt),
                            ]),
                        Section::make('Account')
                            ->description('Customer accounts are created by the storefront checkout.')
                            ->columnSpan(1)
                            ->schema([
                                Text::make('There is no password on a customer record. Orders and lifetime spend are shown on the customer view page.')
                                    ->color('gray')
                                    ->size('sm'),
                            ]),
                    ]),
            ]);
    }
}
