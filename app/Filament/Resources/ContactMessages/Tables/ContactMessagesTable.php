<?php

namespace App\Filament\Resources\ContactMessages\Tables;

use App\Filament\Support\TableDefaults;
use App\Models\ContactMessage;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ContactMessagesTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    IconColumn::make('read_at')
                        ->label('Read')
                        ->boolean()
                        ->state(fn (ContactMessage $record): bool => $record->read_at !== null),
                    TextColumn::make('name')
                        ->searchable()
                        ->weight('medium'),
                    TextColumn::make('email')
                        ->searchable()
                        ->copyable(),
                    TextColumn::make('message')
                        ->searchable()
                        ->wrap()
                        ->limit(300),
                    TextColumn::make('created_at')
                        ->label('Received')
                        ->dateTime()
                        ->sortable(),
                ])
                ->defaultSort('created_at', 'desc')
                ->filters([
                    TernaryFilter::make('read_at')
                        ->label('Read')
                        ->nullable(),
                ])
                ->recordActions([
                    Action::make('markRead')
                        ->label('Mark read')
                        ->icon(Heroicon::OutlinedCheck)
                        ->visible(fn (ContactMessage $record): bool => $record->read_at === null)
                        ->action(fn (ContactMessage $record): bool => $record->update(['read_at' => now()])),
                    Action::make('reply')
                        ->label('Reply')
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->color('gray')
                        ->url(fn (ContactMessage $record): string => 'mailto:'.$record->email),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search messages…',
            'No messages yet',
            'Messages sent from the storefront contact form will appear here.',
        );
    }
}
