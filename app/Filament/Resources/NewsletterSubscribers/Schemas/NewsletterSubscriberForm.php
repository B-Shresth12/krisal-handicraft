<?php

namespace App\Filament\Resources\NewsletterSubscribers\Schemas;

use App\Enums\SubscriberSource;
use App\Enums\SubscriberStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class NewsletterSubscriberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Subscriber')
                            ->description('Emails are stored lowercase.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('email')
                                    ->email()
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),
                                TextInput::make('name')
                                    ->maxLength(255),
                                Select::make('status')
                                    ->options(SubscriberStatus::class)
                                    ->default(SubscriberStatus::Subscribed->value)
                                    ->required(),
                                Select::make('source')
                                    ->options(SubscriberSource::class)
                                    ->default(SubscriberSource::Admin->value)
                                    ->required(),
                            ]),
                        Section::make('Timeline')
                            ->columnSpan(1)
                            ->schema([
                                DateTimePicker::make('subscribed_at')
                                    ->label('Subscribed at')
                                    ->native(false),
                                DateTimePicker::make('unsubscribed_at')
                                    ->label('Unsubscribed at')
                                    ->native(false),
                            ]),
                    ]),
            ]);
    }
}
