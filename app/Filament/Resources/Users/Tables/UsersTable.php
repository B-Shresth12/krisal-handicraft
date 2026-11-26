<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\TableDefaults;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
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
                    TextColumn::make('email')
                        ->searchable()
                        ->sortable()
                        ->copyable(),
                    IconColumn::make('is_active')
                        ->label('Active')
                        ->boolean(),
                    TextColumn::make('created_at')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('name')
                ->filters([
                    TernaryFilter::make('is_active')
                        ->label('Status')
                        ->placeholder('All')
                        ->trueLabel('Active')
                        ->falseLabel('Inactive'),
                ])
                ->recordUrl(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    EditAction::make(),
                ]),
            'Search staff…',
            'No staff accounts yet',
            'Invite the people who manage the store.',
            [CreateAction::make()],
        );
    }
}
