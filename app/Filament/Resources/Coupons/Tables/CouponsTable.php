<?php

namespace App\Filament\Resources\Coupons\Tables;

use App\Enums\CouponType;
use App\Enums\Currency;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Support\TableDefaults;
use App\Models\Coupon;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CouponsTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    TextColumn::make('code')
                        ->searchable()
                        ->sortable()
                        ->copyable()
                        ->weight('medium'),
                    TextColumn::make('type')
                        ->badge(),
                    TextColumn::make('value')
                        ->label('Discount')
                        ->getStateUsing(fn (Coupon $record): string => $record->isFixed()
                            ? Currency::Usd->symbol().number_format((float) $record->value, 2)
                            : rtrim(rtrim(number_format((float) $record->value, 2, '.', ''), '0'), '.').'%')
                        ->alignEnd(),
                    TextColumn::make('effective_value_npr')
                        ->label('Discount (NPR)')
                        ->getStateUsing(fn (Coupon $record): ?string => $record->effective_value_npr === null
                            ? null
                            : Currency::Npr->symbol().' '.number_format($record->effective_value_npr))
                        ->icon(fn (Coupon $record): ?string => $record->isFixed() && ! $record->hasValueNprOverride()
                            ? 'heroicon-m-arrow-path'
                            : null)
                        ->tooltip(fn (Coupon $record): ?string => $record->hasValueNprOverride()
                            ? 'Manual NPR override'
                            : ($record->isFixed() ? 'Auto-converted from USD' : null))
                        ->color('gray'),
                    TextColumn::make('validity')
                        ->badge()
                        ->getStateUsing(fn (Coupon $record): string => $record->validityState())
                        ->formatStateUsing(fn (string $state): string => ucfirst($state))
                        ->color(fn (string $state): string => match ($state) {
                            'active' => 'success',
                            'scheduled' => 'info',
                            'expired' => 'danger',
                            'exhausted' => 'warning',
                            default => 'gray',
                        }),
                    TextColumn::make('usage')
                        ->label('Usage')
                        ->getStateUsing(fn (Coupon $record): string => $record->max_uses === null
                            ? $record->used_count.' used'
                            : $record->used_count.' / '.$record->max_uses)
                        ->badge()
                        ->color(fn (Coupon $record): string => $record->isExhausted() ? 'danger' : 'gray'),
                    TextColumn::make('min_subtotal')
                        ->label('Minimum (USD)')
                        ->money(Currency::Usd->value)
                        ->placeholder('None')
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('expires_at')
                        ->label('Expires')
                        ->date()
                        ->placeholder('Never')
                        ->color(fn (Coupon $record): string => $record->isExpired() ? 'danger' : 'gray')
                        ->sortable(),
                    ToggleColumn::make('is_active')
                        ->label('Active'),
                    TextColumn::make('starts_at')
                        ->label('Starts')
                        ->date()
                        ->placeholder('Immediately')
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('created_at')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('created_at', 'desc')
                ->filters([
                    SelectFilter::make('type')
                        ->options(CouponType::class),
                    TernaryFilter::make('is_active')
                        ->label('Status')
                        ->placeholder('All')
                        ->trueLabel('Active')
                        ->falseLabel('Inactive'),
                ])
                ->recordUrl(fn (Coupon $record): string => CouponResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search coupon codes…',
            'No coupons yet',
            'Create a discount code for the storefront checkout.',
            [CreateAction::make()],
        );
    }
}
