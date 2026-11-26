<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\Currency;
use App\Models\Order;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Order')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('reference')
                            ->copyable()
                            ->weight('medium'),
                        TextEntry::make('status')
                            ->badge(),
                        TextEntry::make('payment_status')
                            ->label('Payment status')
                            ->badge(),
                        TextEntry::make('customer.name')
                            ->label('Customer')
                            ->placeholder('Guest'),
                        TextEntry::make('customer.email')
                            ->label('Email')
                            ->copyable()
                            ->placeholder('—'),
                        TextEntry::make('payment_provider')
                            ->label('Provider')
                            ->badge(),
                        TextEntry::make('placed_at')
                            ->label('Placed')
                            ->dateTime(),
                        TextEntry::make('shipping_method_name')
                            ->label('Shipping method')
                            ->placeholder('—'),
                        TextEntry::make('shipping_country')
                            ->label('Ship to')
                            ->formatStateUsing(fn (?string $state): string => $state
                                ? (config('countries.'.$state) ?? $state)
                                : '—'),
                        TextEntry::make('notes')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make('Totals')
                    ->description('Amounts are snapshots taken when the order was placed; they are never recalculated.')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('subtotal_usd')->label('Subtotal (USD)')->money(Currency::Usd->value),
                        TextEntry::make('discount_usd')->label('Discount (USD)')->money(Currency::Usd->value),
                        TextEntry::make('shipping_usd')->label('Shipping (USD)')->money(Currency::Usd->value),
                        TextEntry::make('tax_usd')->label('Tax (USD)')->money(Currency::Usd->value),
                        TextEntry::make('subtotal_npr')->label('Subtotal (NPR)')->formatStateUsing(self::npr(...)),
                        TextEntry::make('discount_npr')->label('Discount (NPR)')->formatStateUsing(self::npr(...)),
                        TextEntry::make('shipping_npr')->label('Shipping (NPR)')->formatStateUsing(self::npr(...)),
                        TextEntry::make('tax_npr')->label('Tax (NPR)')->formatStateUsing(self::npr(...)),
                        TextEntry::make('total_usd')
                            ->label('Total (USD)')
                            ->money(Currency::Usd->value)
                            ->weight('bold'),
                        TextEntry::make('total_npr')
                            ->label('Total (NPR)')
                            ->formatStateUsing(self::npr(...))
                            ->weight('bold'),
                        TextEntry::make('exchange_rate')
                            ->label('Rate snapshot')
                            ->formatStateUsing(fn ($state): string => '1 USD = '.rtrim(rtrim(number_format((float) $state, 4, '.', ''), '0'), '.').' NPR'),
                        TextEntry::make('display_currency')
                            ->label('Display currency')
                            ->badge(),
                        TextEntry::make('coupon_code')
                            ->label('Coupon')
                            ->badge()
                            ->placeholder('None'),
                    ]),
                Section::make('Items')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Product'),
                                TableColumn::make('Colour'),
                                TableColumn::make('Size'),
                                TableColumn::make('Qty'),
                                TableColumn::make('Unit (USD)'),
                                TableColumn::make('Line (USD)'),
                                TableColumn::make('Line (NPR)'),
                            ])
                            ->schema([
                                TextEntry::make('product_name'),
                                TextEntry::make('color_name')->placeholder('—'),
                                TextEntry::make('size_label')->placeholder('—'),
                                TextEntry::make('quantity'),
                                TextEntry::make('unit_price_usd')->money(Currency::Usd->value),
                                TextEntry::make('line_total_usd')->money(Currency::Usd->value),
                                TextEntry::make('line_total_npr')->formatStateUsing(self::npr(...)),
                            ]),
                    ]),
                Section::make('Addresses')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('shipping_address')
                            ->label('Shipping address')
                            ->state(fn (Order $record): string => self::address($record->shipping_address)),
                        TextEntry::make('billing_address')
                            ->label('Billing address')
                            ->state(fn (Order $record): string => self::address($record->billing_address)),
                    ]),
                Section::make('Payments')
                    ->schema([
                        RepeatableEntry::make('payments')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Provider'),
                                TableColumn::make('Status'),
                                TableColumn::make('Amount (USD)'),
                                TableColumn::make('Amount (NPR)'),
                                TableColumn::make('Reference'),
                                TableColumn::make('Paid at'),
                            ])
                            ->schema([
                                TextEntry::make('provider')->badge(),
                                TextEntry::make('status')->badge(),
                                TextEntry::make('amount_usd')->money(Currency::Usd->value),
                                TextEntry::make('amount_npr')->formatStateUsing(self::npr(...)),
                                TextEntry::make('transaction_reference')->placeholder('—'),
                                TextEntry::make('paid_at')->dateTime()->placeholder('—'),
                            ])
                            ->placeholder('No payments recorded yet.'),
                    ]),
            ]);
    }

    private static function npr(mixed $state): string
    {
        return Currency::Npr->symbol().' '.number_format((float) $state, 2);
    }

    /**
     * @param  array<string, mixed>|null  $address
     */
    private static function address(?array $address): string
    {
        if (blank($address)) {
            return '—';
        }

        $country = $address['country'] ?? null;

        return collect([
            $address['name'] ?? null,
            $address['line1'] ?? null,
            $address['line2'] ?? null,
            $address['city'] ?? null,
            $address['postcode'] ?? null,
            $country ? (config('countries.'.$country) ?? $country) : null,
        ])->filter(fn ($value): bool => filled($value))->implode(', ');
    }
}
