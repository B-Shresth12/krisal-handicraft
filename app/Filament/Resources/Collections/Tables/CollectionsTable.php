<?php

namespace App\Filament\Resources\Collections\Tables;

use App\Filament\Resources\Collections\CollectionResource;
use App\Filament\Support\TableDefaults;
use App\Models\Collection;
use App\Support\CatalogCache;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CollectionsTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    ImageColumn::make('image_path')
                        ->label('Image')
                        ->disk('public')
                        ->imageSize(40),
                    TextColumn::make('name')
                        ->searchable()
                        ->sortable()
                        ->weight('medium'),
                    TextColumn::make('slug')
                        ->searchable()
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('products_count')
                        ->counts('products')
                        ->label('Products')
                        ->badge(),
                    IconColumn::make('is_featured')
                        ->label('Featured')
                        ->boolean(),
                    IconColumn::make('is_active')
                        ->label('Active')
                        ->boolean(),
                    TextColumn::make('created_at')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('sort_order')
                ->reorderable('sort_order')
                // Reordering writes through the query builder (no model events).
                ->afterReordering(fn () => app(CatalogCache::class)->bump())
                ->filters([
                    TernaryFilter::make('is_featured')
                        ->label('Featured')
                        ->placeholder('All')
                        ->trueLabel('Featured')
                        ->falseLabel('Not featured'),
                    TernaryFilter::make('is_active')
                        ->label('Status')
                        ->placeholder('All')
                        ->trueLabel('Active')
                        ->falseLabel('Inactive'),
                ])
                ->recordUrl(fn (Collection $record): string => CollectionResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    EditAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search collections…',
            'No collections yet',
            'Group products into collections for the storefront.',
            [CreateAction::make()],
        );
    }
}
