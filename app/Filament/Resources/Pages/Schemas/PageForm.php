<?php

namespace App\Filament\Resources\Pages\Schemas;

use Closure;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('title')
                    ->required()
                    ->maxLength(255),
                RichEditor::make('content')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        // The editor state is HTML or a Tiptap document, so check it as text.
                        $text = is_string($value) ? $value : (string) json_encode($value);

                        if (preg_match('/Your Company Name|\[Your [^\]]+\]/i', $text, $match)) {
                            $fail("Replace the placeholder \"{$match[0]}\" before saving.");
                        }
                    })
                    ->fileAttachmentsDisk('public')
                    ->fileAttachmentsDirectory('pages')
                    ->extraInputAttributes(['style' => 'min-height: 32rem']),
            ]);
    }
}
