<?php

namespace App\Filament\Resources\Pages\Tables;

use App\Filament\Support\TableDefaults;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    TextColumn::make('title')
                        ->searchable()
                        ->sortable()
                        ->weight('medium'),
                    TextColumn::make('slug')
                        ->label('Storefront URL')
                        ->prefix('/'),
                    TextColumn::make('updated_at')
                        ->label('Last updated')
                        ->dateTime()
                        ->sortable(),
                ])
                ->defaultSort('id')
                ->recordActions([
                    EditAction::make(),
                ]),
            'Search pages…',
            'No pages yet',
        );
    }
}
