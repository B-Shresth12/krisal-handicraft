<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Support\TableDefaults;
use App\Models\Category;
use App\Support\CatalogCache;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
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
                ->recordUrl(fn (Category $record): string => CategoryResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    EditAction::make(),
                    DeleteAction::make()
                        ->disabled(fn (Category $record): bool => $record->products()->exists()),
                ]),
            'Search categories…',
            'No categories yet',
            'Create a category to organise the catalog.',
            [CreateAction::make()],
        );
    }
}
