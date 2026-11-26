<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Models\Customer;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CustomerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Customer')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')
                            ->weight('medium'),
                        TextEntry::make('email')
                            ->copyable(),
                        TextEntry::make('phone')
                            ->placeholder('—'),
                        TextEntry::make('country')
                            ->formatStateUsing(fn (?string $state): string => $state
                                ? (config('countries.'.$state) ?? $state)
                                : '—'),
                        TextEntry::make('lifetime_spend_usd')
                            ->label('Lifetime spend (USD)')
                            ->money('USD')
                            ->placeholder('$0.00'),
                        TextEntry::make('orders_count')
                            ->label('Orders')
                            ->state(fn (Customer $record): int => $record->orders()->count()),
                        TextEntry::make('created_at')
                            ->label('Customer since')
                            ->dateTime(),
                    ]),
            ]);
    }
}
