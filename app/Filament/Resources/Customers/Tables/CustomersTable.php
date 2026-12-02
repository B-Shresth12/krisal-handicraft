<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Support\TableDefaults;
use App\Models\Customer;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->withCount('orders')
                    ->withSum(
                        ['orders as orders_sum_total_usd' => fn (Builder $orders): Builder => $orders->where('status', '!=', 'cancelled')],
                        'total_usd',
                    ))
                ->columns([
                    TextColumn::make('name')
                        ->searchable()
                        ->sortable()
                        ->weight('medium'),
                    TextColumn::make('email')
                        ->searchable()
                        ->sortable()
                        ->copyable(),
                    TextColumn::make('phone')
                        ->searchable()
                        ->placeholder('—')
                        ->toggleable(),
                    TextColumn::make('country')
                        ->formatStateUsing(fn (?string $state): string => $state
                            ? (config('countries.'.$state) ?? $state)
                            : '—')
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('orders_count')
                        ->label('Orders')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('orders_sum_total_usd')
                        ->label('Lifetime spend (USD)')
                        ->money('USD')
                        ->sortable(),
                    TextColumn::make('created_at')
                        ->label('Customer since')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('created_at', 'desc')
                ->filters([
                    SelectFilter::make('country')
                        ->options(config('countries'))
                        ->searchable(),
                ])
                ->recordUrl(fn (Customer $record): string => CustomerResource::getUrl('view', ['record' => $record]))
                ->recordActions([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search customers by name or email…',
            'No customers yet',
            'Customers are created when an order is placed with their email.',
            [CreateAction::make()],
        );
    }
}
