<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\TableDefaults;
use App\Models\Order;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->with(['customer:id,name,email'])
                    ->withCount('items'))
                ->columns([
                    TextColumn::make('reference')
                        ->searchable()
                        ->sortable()
                        ->copyable()
                        ->weight('medium'),
                    TextColumn::make('customer.name')
                        ->label('Customer')
                        ->searchable()
                        ->sortable()
                        ->description(fn (Order $record): ?string => $record->customer?->email)
                        ->placeholder('Guest'),
                    TextColumn::make('status')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('payment_status')
                        ->label('Payment')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('payment_provider')
                        ->label('Provider')
                        ->badge()
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('total_usd')
                        ->label('Total (USD)')
                        ->money(Currency::Usd->value)
                        ->sortable(),
                    TextColumn::make('total_npr')
                        ->label('Total (NPR)')
                        ->formatStateUsing(fn ($state): string => Currency::Npr->symbol().' '.number_format((float) $state, 2))
                        ->sortable(),
                    TextColumn::make('shipping_country')
                        ->label('Ship to')
                        ->formatStateUsing(fn (?string $state): string => $state
                            ? (config('countries.'.$state) ?? $state)
                            : '—')
                        ->sortable()
                        ->toggleable(),
                    TextColumn::make('placed_at')
                        ->label('Placed')
                        ->dateTime()
                        ->sortable(),
                    TextColumn::make('items_count')
                        ->label('Items')
                        ->badge()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('placed_at', 'desc')
                ->filters([
                    SelectFilter::make('status')
                        ->options(OrderStatus::class),
                    SelectFilter::make('payment_status')
                        ->options(PaymentStatus::class),
                    SelectFilter::make('payment_provider')
                        ->label('Provider')
                        ->options(PaymentProvider::class),
                    SelectFilter::make('shipping_country')
                        ->label('Country')
                        ->options(config('countries'))
                        ->searchable(),
                    Filter::make('placed_at')
                        ->label('Placed between')
                        ->form([
                            DatePicker::make('from')->label('From')->native(false),
                            DatePicker::make('until')->label('Until')->native(false),
                        ])
                        ->query(fn (Builder $query, array $data): Builder => $query
                            ->when($data['from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('placed_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('placed_at', '<=', $date))),
                ])
                ->recordUrl(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record]))
                ->recordActions([
                    ViewAction::make(),
                ]),
            'Search by reference, customer name or email…',
            'No orders yet',
            'Orders placed by the storefront or API will appear here.',
        );
    }
}
