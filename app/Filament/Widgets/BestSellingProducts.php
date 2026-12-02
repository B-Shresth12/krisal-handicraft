<?php

namespace App\Filament\Widgets;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class BestSellingProducts extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    // Five-row queries: render with the page instead of an empty box first.
    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->heading('Best-selling products · units')
            ->query(
                Product::query()
                    ->withSum(
                        ['orderItems as units_sold' => fn (Builder $items): Builder => $items
                            ->whereHas('order', fn (Builder $orders): Builder => $orders
                                ->where('status', '!=', OrderStatus::Cancelled->value))],
                        'quantity',
                    )
                    ->whereHas('orderItems', fn (Builder $items): Builder => $items
                        ->whereHas('order', fn (Builder $orders): Builder => $orders
                            ->where('status', '!=', OrderStatus::Cancelled->value)))
                    ->orderByDesc('units_sold')
                    ->limit(5),
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label('Product')
                    ->weight('medium')
                    ->wrap()
                    ->url(fn (Product $record): string => ProductResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('units_sold')
                    ->label('Units sold')
                    ->badge()
                    ->color('success'),
                TextColumn::make('price')
                    ->label('Price (USD)')
                    ->money(Currency::Usd->value),
            ]);
    }
}
