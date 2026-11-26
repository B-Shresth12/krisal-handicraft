<?php

namespace App\Filament\Resources\NewsletterSubscribers\Tables;

use App\Enums\SubscriberStatus;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Support\TableDefaults;
use App\Models\NewsletterSubscriber;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class NewsletterSubscribersTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    TextColumn::make('email')
                        ->searchable()
                        ->sortable()
                        ->copyable()
                        ->weight('medium'),
                    TextColumn::make('name')
                        ->searchable()
                        ->placeholder('—'),
                    TextColumn::make('status')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('source')
                        ->badge(),
                    TextColumn::make('subscribed_at')
                        ->label('Subscribed')
                        ->dateTime()
                        ->sortable()
                        ->placeholder('—'),
                    TextColumn::make('unsubscribed_at')
                        ->label('Unsubscribed')
                        ->dateTime()
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('created_at')
                        ->dateTime()
                        ->sortable()
                        ->toggleable(isToggledHiddenByDefault: true),
                ])
                ->defaultSort('created_at', 'desc')
                ->filters([
                    SelectFilter::make('status')
                        ->options(SubscriberStatus::class),
                ])
                ->recordUrl(fn (NewsletterSubscriber $record): string => NewsletterSubscriberResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    Action::make('unsubscribe')
                        ->label('Unsubscribe')
                        ->icon(Heroicon::OutlinedEnvelopeOpen)
                        ->color('warning')
                        ->visible(fn (NewsletterSubscriber $record): bool => $record->status === SubscriberStatus::Subscribed)
                        ->requiresConfirmation()
                        ->action(fn (NewsletterSubscriber $record): bool => $record->update([
                            'status' => SubscriberStatus::Unsubscribed,
                            'unsubscribed_at' => now(),
                        ]))
                        ->successNotificationTitle('Subscriber unsubscribed'),
                    Action::make('resubscribe')
                        ->label('Resubscribe')
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->color('success')
                        ->visible(fn (NewsletterSubscriber $record): bool => $record->status === SubscriberStatus::Unsubscribed)
                        ->requiresConfirmation()
                        ->action(fn (NewsletterSubscriber $record): bool => $record->update([
                            'status' => SubscriberStatus::Subscribed,
                            'unsubscribed_at' => null,
                        ]))
                        ->successNotificationTitle('Subscriber resubscribed'),
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search subscribers…',
            'No subscribers yet',
            'Newsletter signups from the home page and footer will appear here.',
            [CreateAction::make()],
        );
    }
}
