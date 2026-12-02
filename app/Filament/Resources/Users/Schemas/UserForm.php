<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Account')
                            ->description('Staff can sign in to the admin panel with these credentials.')
                            ->columns(2)
                            ->columnSpan(['xl' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedUser)
                                    ->placeholder('Full name'),
                                TextInput::make('email')
                                    ->email()
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon(Heroicon::OutlinedEnvelope)
                                    ->placeholder('name@krisalhandicraft.com'),
                                TextInput::make('password')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (string $operation): bool => $operation === 'create')
                                    ->dehydrated(fn (?string $state): bool => filled($state))
                                    ->maxLength(255)
                                    ->helperText(fn (string $operation): string => $operation === 'edit'
                                        ? 'Leave blank to keep the current password.'
                                        : 'At least 8 characters.')
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Access')
                            ->description('Inactive staff cannot sign in.')
                            ->columnSpan(1)
                            ->schema([
                                Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true)
                                    ->disabled(fn (?User $record): bool => $record !== null && ! auth()->user()?->can('deactivate', $record)),
                            ]),
                    ]),
            ]);
    }
}
