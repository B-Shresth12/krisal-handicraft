<?php

namespace App\Filament\Resources\TeamMembers\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TeamMemberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Team member')
                            ->description('The people behind the workshop.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Full name'),
                                TextInput::make('role')
                                    ->maxLength(255)
                                    ->placeholder('Owner, maker, photographer…'),
                                Textarea::make('bio')
                                    ->rows(5)
                                    ->columnSpanFull()
                                    ->placeholder('A short introduction shown on the about page.'),
                                FileUpload::make('photo')
                                    ->label('Photo')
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
                            ->description('Inactive members stay in the admin but are hidden from the storefront.')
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
