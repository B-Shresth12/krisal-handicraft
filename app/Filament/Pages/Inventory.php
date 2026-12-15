<?php

namespace App\Filament\Pages;

use App\Enums\StockMovementReason;
use App\Enums\StockStatus;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\TableDefaults;
use App\Models\Product;
use App\Models\ProductSize;
use App\Services\StockService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class Inventory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Inventory';

    protected static ?string $navigationLabel = 'Stock';

    protected static ?string $slug = 'inventory';

    protected string $view = 'filament.pages.inventory';

    public function table(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->query(Product::query()->with('category')->withCount('sizes'))
                ->columns([
                    TextColumn::make('name')
                        ->searchable()
                        ->sortable()
                        ->weight('medium')
                        ->wrap(),
                    TextColumn::make('category.name')
                        ->label('Category')
                        ->sortable()
                        ->placeholder('—'),
                    TextColumn::make('stock_quantity')
                        ->label('Stock')
                        ->numeric()
                        ->sortable()
                        ->alignCenter(),
                    TextColumn::make('stock_status')
                        ->label('Status')
                        ->badge()
                        ->getStateUsing(fn (Product $record): string => $record->stock_status->value)
                        ->formatStateUsing(fn (string $state): string => ucwords(str_replace('_', ' ', $state)))
                        ->color(fn (string $state): string => match ($state) {
                            StockStatus::InStock->value => 'success',
                            StockStatus::LowStock->value => 'warning',
                            StockStatus::OutOfStock->value => 'danger',
                        }),
                    TextColumn::make('updated_at')
                        ->label('Last updated')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('name')
                ->filters([
                    SelectFilter::make('category_id')
                        ->label('Category')
                        ->relationship('category', 'name')
                        ->searchable()
                        ->preload(),
                    Filter::make('stock_status')
                        ->label('Stock status')
                        ->form([
                            Select::make('value')
                                ->label('Status')
                                ->options([
                                    StockStatus::InStock->value => 'In stock',
                                    StockStatus::LowStock->value => 'Low stock',
                                    StockStatus::OutOfStock->value => 'Out of stock',
                                ]),
                        ])
                        ->query(function (Builder $query, array $data): Builder {
                            $threshold = (int) config('shop.low_stock_threshold', 2);

                            return match ($data['value'] ?? null) {
                                StockStatus::OutOfStock->value => $query->where('stock_quantity', '<=', 0),
                                StockStatus::LowStock->value => $query->whereBetween('stock_quantity', [1, $threshold]),
                                StockStatus::InStock->value => $query->where('stock_quantity', '>', $threshold),
                                default => $query,
                            };
                        }),
                ])
                ->recordUrl(fn (Product $record): string => ProductResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    Action::make('adjustStock')
                        ->label('Adjust stock')
                        ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                        ->schema([
                            // A product with sizes is stocked per size.
                            Select::make('size_id')
                                ->label('Size')
                                ->options(fn (Product $record): array => $record->sizes()->orderBy('sort_order')->orderBy('id')
                                    ->get(['id', 'label', 'stock_quantity'])
                                    ->mapWithKeys(fn (ProductSize $size): array => [$size->id => "{$size->label} ({$size->stock_quantity} in stock)"])
                                    ->all())
                                ->visible(fn (Product $record): bool => $record->sizes_count > 0)
                                ->required(),
                            Select::make('mode')
                                ->label('Operation')
                                ->options([
                                    'add' => 'Add units',
                                    'remove' => 'Remove units',
                                    'set' => 'Set quantity',
                                ])
                                ->default('add')
                                ->required()
                                ->live(),
                            TextInput::make('quantity')
                                ->label('Quantity')
                                ->numeric()
                                ->integer()
                                ->minValue(fn (Get $get): int => $get('mode') === 'set' ? 0 : 1)
                                ->required(),
                            Textarea::make('note')
                                ->label('Reason / note')
                                ->rows(2)
                                ->maxLength(255),
                        ])
                        ->action(function (Product $record, array $data): void {
                            $quantity = (int) $data['quantity'];
                            $size = isset($data['size_id']) ? $record->sizes()->findOrFail($data['size_id']) : null;

                            $delta = match ($data['mode']) {
                                'add' => $quantity,
                                'remove' => -$quantity,
                                'set' => $quantity - (int) ($size ?? $record)->stock_quantity,
                                default => 0,
                            };

                            if ($delta === 0) {
                                Notification::make()
                                    ->info()
                                    ->title('Stock is already at the requested quantity')
                                    ->send();

                                return;
                            }

                            try {
                                app(StockService::class)->adjust(
                                    product: $record,
                                    delta: $delta,
                                    reason: StockMovementReason::Manual,
                                    note: $data['note'] ?? null,
                                    userId: auth()->id(),
                                    size: $size,
                                );
                            } catch (InsufficientStockException $exception) {
                                Notification::make()
                                    ->danger()
                                    ->title('Adjustment refused')
                                    ->body($exception->getMessage())
                                    ->send();

                                return;
                            }

                            $this->dispatch('stock-adjusted');

                            Notification::make()
                                ->success()
                                ->title('Stock updated')
                                ->body('New quantity: '.($size ?? $record)->fresh()->stock_quantity)
                                ->send();
                        }),
                ]),
            'Search products…',
            'No products in the catalog yet',
            'Add products before tracking stock movements.',
        );
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active;
    }
}
