<?php

namespace App\Filament\Resources\Reviews\Schemas;

use App\Enums\ReviewSource;
use App\Enums\ReviewStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Review')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                Select::make('product_id')
                                    ->label('Product')
                                    ->relationship('product', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->placeholder('Not linked to a product'),
                                TextInput::make('author_name')
                                    ->label('Author')
                                    ->required()
                                    ->maxLength(255),
                                Select::make('rating')
                                    ->options([
                                        1 => '1 star',
                                        2 => '2 stars',
                                        3 => '3 stars',
                                        4 => '4 stars',
                                        5 => '5 stars',
                                    ])
                                    ->required(),
                                DatePicker::make('reviewed_at')
                                    ->label('Reviewed on')
                                    ->native(false),
                                Textarea::make('comment')
                                    ->rows(5)
                                    ->columnSpanFull(),
                                TextInput::make('title')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                            ]),
                        Grid::make(1)
                            ->columnSpan(1)
                            ->schema([
                                Section::make('Moderation')
                                    ->description('Only approved reviews count towards the product rating and review count; changing the status updates them.')
                                    ->schema([
                                        Select::make('status')
                                            ->options(ReviewStatus::class)
                                            ->default(ReviewStatus::Pending->value)
                                            ->required(),
                                        Toggle::make('is_featured')
                                            ->label('Featured'),
                                    ]),
                                Section::make('Source')
                                    ->schema([
                                        Select::make('source')
                                            ->options(ReviewSource::class)
                                            ->default(ReviewSource::Storefront->value)
                                            ->required(),
                                        TextInput::make('product_title')
                                            ->label('Product title snapshot')
                                            ->maxLength(255),
                                        TextInput::make('product_public_id')
                                            ->label('Product public ID')
                                            ->maxLength(255),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
