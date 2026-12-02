<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Enums\ReviewSource;
use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\TableDefaults;
use App\Models\Review;
use App\Support\CatalogCache;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return TableDefaults::apply(
            $table
                ->columns([
                    TextColumn::make('rating')
                        ->badge()
                        ->formatStateUsing(fn (int $state): string => $state.' ★')
                        ->color(fn (int $state): string => match (true) {
                            $state >= 4 => 'success',
                            $state === 3 => 'warning',
                            default => 'danger',
                        })
                        ->sortable(),
                    TextColumn::make('author_name')
                        ->label('Author')
                        ->searchable()
                        ->sortable()
                        ->weight('medium'),
                    TextColumn::make('product_title')
                        ->label('Product')
                        ->searchable()
                        ->limit(50)
                        ->placeholder('—'),
                    TextColumn::make('status')
                        ->badge()
                        ->sortable(),
                    ToggleColumn::make('is_featured')
                        ->label('Featured'),
                    TextColumn::make('reviewed_at')
                        ->label('Reviewed')
                        ->date()
                        ->sortable(),
                    TextColumn::make('source')
                        ->badge()
                        ->color('gray')
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('product_public_id')
                        ->label('Public ID')
                        ->toggleable(isToggledHiddenByDefault: true),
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
                    SelectFilter::make('status')
                        ->options(ReviewStatus::class),
                    SelectFilter::make('source')
                        ->options(ReviewSource::class),
                    SelectFilter::make('rating')
                        ->options([
                            1 => '1 star',
                            2 => '2 stars',
                            3 => '3 stars',
                            4 => '4 stars',
                            5 => '5 stars',
                        ]),
                    TernaryFilter::make('is_featured')
                        ->label('Featured')
                        ->placeholder('All')
                        ->trueLabel('Featured only')
                        ->falseLabel('Not featured'),
                ])
                ->recordUrl(fn (Review $record): string => ReviewResource::getUrl('edit', ['record' => $record]))
                ->recordActions([
                    Action::make('approve')
                        ->label('Approve')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->visible(fn (Review $record): bool => $record->status !== ReviewStatus::Approved)
                        ->action(fn (Review $record): bool => $record->update(['status' => ReviewStatus::Approved]))
                        ->successNotificationTitle('Review approved'),
                    Action::make('reject')
                        ->label('Reject')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (Review $record): bool => $record->status !== ReviewStatus::Rejected)
                        ->action(fn (Review $record): bool => $record->update(['status' => ReviewStatus::Rejected]))
                        ->successNotificationTitle('Review rejected'),
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                ->toolbarActions([
                    BulkActionGroup::make([
                        BulkAction::make('approve')
                            ->label('Approve selected')
                            ->icon(Heroicon::OutlinedCheckCircle)
                            ->color('success')
                            ->action(fn (Collection $records) => $records->each(
                                fn (Review $record) => $record->update(['status' => ReviewStatus::Approved]),
                            ))
                            ->successNotificationTitle('Selected reviews approved')
                            ->deselectRecordsAfterCompletion(),
                        BulkAction::make('reject')
                            ->label('Reject selected')
                            ->icon(Heroicon::OutlinedXCircle)
                            ->color('danger')
                            ->action(fn (Collection $records) => $records->each(
                                fn (Review $record) => $record->update(['status' => ReviewStatus::Rejected]),
                            ))
                            ->successNotificationTitle('Selected reviews rejected')
                            ->deselectRecordsAfterCompletion(),
                        DeleteBulkAction::make(),
                    ]),
                ]),
            'Search reviews…',
            'No reviews yet',
            'Reviews imported from Etsy or left by storefront customers will appear here.',
            [CreateAction::make()],
        );
    }
}
