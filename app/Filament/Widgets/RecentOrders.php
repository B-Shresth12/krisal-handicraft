<?php

namespace App\Filament\Widgets;

use App\Enums\Currency;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentOrders extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    // Five-row queries: render with the page instead of an empty box first.
    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recent orders')
            ->query(
                Order::query()
                    ->with('customer:id,name,email')
                    ->latest('placed_at')
                    ->limit(5),
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('reference')
                    ->label('Reference')
                    ->weight('medium')
                    ->url(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])),
                TextColumn::make('customer.name')
                    ->label('Customer')
                    ->description(fn (Order $record): ?string => $record->customer?->email)
                    ->placeholder('Guest'),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('total_usd')
                    ->label('Total (USD)')
                    ->money(Currency::Usd->value),
                TextColumn::make('placed_at')
                    ->label('Placed')
                    ->dateTime(),
            ]);
    }
}
