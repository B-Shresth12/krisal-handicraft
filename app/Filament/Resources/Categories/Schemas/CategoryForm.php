<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Category')
                            ->description('The name and URL shown for this category on the storefront.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedTag)
                                    ->placeholder('Singing Bowls'),
                                TextInput::make('slug')
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon(Heroicon::OutlinedLink)
                                    ->helperText('Lowercase, hyphen-separated. Used in the storefront URL.')
                                    ->placeholder('singing-bowls'),
                                Textarea::make('description')
                                    ->rows(3)
                                    ->maxLength(255)
                                    ->columnSpanFull()
                                    ->helperText('A short introduction shown above the product grid.')
                                    ->placeholder('Hand-hammered singing bowls from the Kathmandu valley.'),
                            ]),
                        Section::make('Visibility')
                            ->description('Inactive categories stay in the admin but are hidden from the storefront.')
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
