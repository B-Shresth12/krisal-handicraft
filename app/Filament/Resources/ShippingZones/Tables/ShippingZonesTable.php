<?php

namespace App\Filament\Resources\ShippingZones\Tables;

use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Filament\Support\TableDefaults;
use App\Models\ShippingZone;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ShippingZonesTable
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
                    IconColumn::make('is_worldwide')
                        ->label('Worldwide')
                        ->boolean(),
                    TextColumn::make('countries')
                        ->label('Countries')
                        ->getStateUsing(fn (ShippingZone $record): string => $record->is_worldwide
                            ? 'All countries'
                            : (string) count($record->countries ?? []))
                        ->badge()
                        ->color(fn (ShippingZone $record): string => $record->is_worldwide ? 'info' : 'gray'),
                    TextColumn::make('methods_count')
                        ->counts('methods')
                        ->label('Methods')
                        ->badge(),
                    ToggleColumn::make('is_active')
                        ->label('Active'),
                    TextColumn::make('updated_at')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('sort_order')
                ->reorderable('sort_order')
                ->filters([
                    TernaryFilter::make('is_active')
                        ->label('Status')
                        ->placeholder('All')
                        ->trueLabel('Active')
                        ->falseLabel('Inactive'),
                ])
                ->recordUrl(fn (ShippingZone $record): string => ShippingZoneResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search shipping zones…',
            'No shipping zones yet',
            'Add the zones and methods used to calculate delivery.',
            [CreateAction::make()],
        );
    }
}
