<?php

namespace App\Filament\Widgets;

use App\Models\StockMovement;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class RecentStockMovements extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recent stock movements')
            ->query(StockMovement::query()->with(['product:id,name', 'user:id,name', 'order:id,reference']))
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('product.name')
                    ->label('Product')
                    ->searchable()
                    ->limit(40),
                TextColumn::make('delta')
                    ->label('Change')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state): string => $state >= 0 ? 'success' : 'danger'),
                TextColumn::make('quantity_after')
                    ->label('After')
                    ->numeric(),
                TextColumn::make('reason')
                    ->badge(),
                TextColumn::make('order.reference')
                    ->label('Order')
                    ->placeholder('—'),
                TextColumn::make('user.name')
                    ->label('By')
                    ->placeholder('System'),
                TextColumn::make('note')
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25])
            ->defaultPaginationPageOption(10);
    }

    #[On('stock-adjusted')]
    public function refreshAfterAdjustment(): void
    {
        $this->resetPage();
    }
}
