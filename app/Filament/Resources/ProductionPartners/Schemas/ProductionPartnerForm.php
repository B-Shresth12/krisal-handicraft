<?php

namespace App\Filament\Resources\ProductionPartners\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductionPartnerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Production partner')
                            ->description('Workshops and manufacturers that produce the catalog.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Workshop name'),
                                TextInput::make('location')
                                    ->maxLength(255)
                                    ->placeholder('Kathmandu, Nepal'),
                                Textarea::make('description')
                                    ->rows(5)
                                    ->columnSpanFull()
                                    ->placeholder('What the partner makes and how they work.'),
                                FileUpload::make('logo')
                                    ->label('Logo')
                                    ->image()
                                    ->disk('public')
                                    ->directory('branding')
                                    ->maxSize(8192)
                                    ->imageResizeTargetWidth(1200)
                                    ->imageResizeMode('contain')
                                    ->imageResizeUpscale(false)
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Visibility')
                            ->description('Inactive partners stay in the admin but are hidden from the storefront.')
                            ->columnSpan(1)
                            ->schema([
                                Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true),
                            ]),
                    ]),
            ]);
    }
}
