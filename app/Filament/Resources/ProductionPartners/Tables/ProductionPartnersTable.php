<?php

namespace App\Filament\Resources\ProductionPartners\Tables;

use App\Filament\Resources\ProductionPartners\ProductionPartnerResource;
use App\Filament\Support\TableDefaults;
use App\Models\ProductionPartner;
use App\Support\CatalogCache;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProductionPartnersTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    ImageColumn::make('logo')
                        ->label('')
                        ->disk('public')
                        ->imageSize(44)
                        ->square()
                        ->checkFileExistence(false),
                    TextColumn::make('name')
                        ->searchable()
                        ->sortable()
                        ->weight('medium'),
                    TextColumn::make('location')
                        ->searchable()
                        ->sortable(),
                    ToggleColumn::make('is_active')
                        ->label('Active'),
                    TextColumn::make('updated_at')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('sort_order')
                ->reorderable('sort_order')
                // Reordering writes through the query builder (no model events).
                ->afterReordering(fn () => app(CatalogCache::class)->bump())
                ->filters([
                    TernaryFilter::make('is_active')
                        ->label('Status')
                        ->placeholder('All')
                        ->trueLabel('Active')
                        ->falseLabel('Inactive'),
                ])
                ->recordUrl(fn (ProductionPartner $record): string => ProductionPartnerResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search production partners…',
            'No production partners yet',
            'Document the workshops that make the catalog.',
            [CreateAction::make()],
        );
    }
}
