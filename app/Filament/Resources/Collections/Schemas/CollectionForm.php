<?php

namespace App\Filament\Resources\Collections\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class CollectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Collection')
                            ->description('A curated group of products shown together on the storefront.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedRectangleGroup)
                                    ->placeholder('Chakra Sets'),
                                TextInput::make('slug')
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon(Heroicon::OutlinedLink)
                                    ->helperText('Lowercase, hyphen-separated. Used in the storefront URL.')
                                    ->placeholder('chakra-sets'),
                                Textarea::make('description')
                                    ->rows(3)
                                    ->maxLength(255)
                                    ->columnSpanFull()
                                    ->placeholder('Seven bowls tuned to the body’s energy centres.'),
                                FileUpload::make('image_path')
                                    ->label('Cover image')
                                    ->image()
                                    ->disk('public')
                                    ->directory('catalog')
                                    ->maxSize(8192)
                                    ->imageResizeTargetWidth(1600)
                                    ->imageResizeMode('contain')
                                    ->imageResizeUpscale(false)
                                    ->helperText('Used on the collection card and header.')
                                    ->columnSpanFull(),
                            ]),
                        Grid::make(1)
                            ->columnSpan(1)
                            ->schema([
                                Section::make('Visibility')
                                    ->description('Control where the collection appears.')
                                    ->schema([
                                        Toggle::make('is_active')
                                            ->label('Active')
                                            ->default(true),
                                        Toggle::make('is_featured')
                                            ->label('Featured on the homepage')
                                            ->default(false),
                                    ]),
                                Section::make('Products')
                                    ->description('Search the catalog and pick every product in this collection.')
                                    ->schema([
                                        Select::make('products')
                                            ->relationship('products', 'name')
                                            ->multiple()
                                            ->searchable()
                                            ->preload(),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
