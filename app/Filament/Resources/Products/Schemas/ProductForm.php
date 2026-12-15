<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Support\MoneyFields;
use App\Models\Product;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Tabs::make('Product')
                            ->columnSpan(['xl' => 2])
                            ->tabs([
                                Tab::make('Basics')
                                    ->icon(Heroicon::OutlinedCube)
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('name')
                                            ->required()
                                            ->maxLength(255)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (Get $get, Set $set, string $operation, ?string $old, mixed $state): void {
                                                if ($operation !== 'create') {
                                                    return;
                                                }

                                                // Only keep the slug in sync while it is still
                                                // the automatically generated value (or empty).
                                                $currentSlug = (string) $get('slug');
                                                $previousAutoSlug = blank($old) ? '' : Str::slug($old);

                                                if (blank($currentSlug) || $currentSlug === $previousAutoSlug) {
                                                    $set('slug', Str::slug((string) $state));
                                                }
                                            })
                                            ->placeholder('Tibetan Singing Bowl')
                                            ->columnSpanFull(),
                                        TextInput::make('slug')
                                            ->required()
                                            ->maxLength(255)
                                            ->unique(ignoreRecord: true)
                                            ->prefixIcon(Heroicon::OutlinedLink)
                                            ->helperText('Generated from the name until you edit it.')
                                            ->placeholder('tibetan-singing-bowl'),
                                        TextInput::make('public_id')
                                            ->label('Public ID')
                                            ->default(fn (): string => Product::nextPublicId())
                                            ->required()
                                            ->maxLength(255)
                                            ->unique(ignoreRecord: true)
                                            ->helperText('Stable identifier used by the storefront.'),
                                        Select::make('category_id')
                                            ->relationship('category', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->columnSpanFull(),
                                        Textarea::make('short_description')
                                            ->rows(2)
                                            ->maxLength(255)
                                            ->placeholder('One sentence shown on product cards.')
                                            ->columnSpanFull(),
                                        Textarea::make('description')
                                            ->rows(6)
                                            ->columnSpanFull(),
                                    ]),

                                Tab::make('Pricing & stock')
                                    ->icon(Heroicon::OutlinedBanknotes)
                                    ->columns(2)
                                    ->schema([
                                        // With sizes, the product shows its lowest size price and total size stock.
                                        ...array_map(
                                            fn (TextInput $field): TextInput => $field->visible(fn (Get $get): bool => blank($get('sizes'))),
                                            MoneyFields::make('price', 'Price', required: true),
                                        ),
                                        ...MoneyFields::make('compare_at_price', 'Compare-at price', compareTo: 'price'),
                                        TextInput::make('stock_quantity')
                                            ->label('Stock quantity')
                                            ->numeric()
                                            ->integer()
                                            ->required()
                                            ->minValue(0)
                                            ->default(0)
                                            ->prefixIcon(Heroicon::OutlinedArchiveBox)
                                            ->visible(fn (Get $get): bool => blank($get('sizes')))
                                            ->helperText('The in stock, low stock and out of stock status is derived from this.'),
                                        Section::make('Sizes')
                                            ->description('Each size is sold at its own price and has its own stock. With sizes, the product price and stock above are replaced by the lowest size price and the total stock.')
                                            ->columnSpanFull()
                                            ->schema([
                                                Repeater::make('sizes')
                                                    ->relationship()
                                                    ->orderColumn('sort_order')
                                                    ->columns(2)
                                                    ->defaultItems(0)
                                                    ->live()
                                                    ->addActionLabel('Add size')
                                                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                                                    ->schema([
                                                        TextInput::make('label')
                                                            ->required()
                                                            ->distinct()
                                                            ->maxLength(255),
                                                        TextInput::make('stock_quantity')
                                                            ->label('Stock quantity')
                                                            ->numeric()
                                                            ->integer()
                                                            ->required()
                                                            ->minValue(0)
                                                            ->default(0)
                                                            ->prefixIcon(Heroicon::OutlinedArchiveBox),
                                                        ...MoneyFields::make('price', 'Price', required: true),
                                                    ]),
                                            ]),
                                    ]),

                                Tab::make('Media & options')
                                    ->icon(Heroicon::OutlinedPhoto)
                                    ->schema([
                                        Section::make('Images')
                                            ->schema([
                                                Repeater::make('images')
                                                    ->relationship()
                                                    ->orderColumn('sort_order')
                                                    ->columns(2)
                                                    ->defaultItems(0)
                                                    ->addActionLabel('Add image')
                                                    ->itemLabel(fn (array $state): ?string => $state['alt_text'] ?? null)
                                                    ->helperText('The first image is the primary one shown in listings. Active products need at least one.')
                                                    ->minItems(fn (Get $get): int => $get('is_active') ? 1 : 0)
                                                    ->validationMessages(['min' => 'Add at least one image before making the product active.'])
                                                    ->schema([
                                                        FileUpload::make('path')
                                                            ->label('Image')
                                                            ->distinct()
                                                            ->image()
                                                            ->disk('public')
                                                            ->directory('catalog')
                                                            ->maxSize(8192)
                                                            ->helperText('JPG, PNG, WebP or GIF, up to 8 MB. If a file is rejected, delete this row before leaving the page.')
                                                            // A failed or oversized upload reaches the server as a non-image; say what is allowed.
                                                            ->validationMessages([
                                                                'max' => 'The image may not be larger than 8 MB.',
                                                                'mimetypes' => 'Upload a JPG, PNG, WebP or GIF image no larger than 8 MB.',
                                                                'image' => 'Upload a JPG, PNG, WebP or GIF image no larger than 8 MB.',
                                                            ])
                                                            ->imageResizeTargetWidth(1600)
                                                            ->imageResizeMode('contain')
                                                            ->imageResizeUpscale(false)
                                                            ->required()
                                                            ->columnSpanFull(),
                                                        TextInput::make('alt_text')
                                                            ->label('Alt text')
                                                            ->maxLength(255),
                                                    ]),
                                            ]),
                                        Section::make('Colours')
                                            ->schema([
                                                Repeater::make('colors')
                                                    ->relationship()
                                                    ->orderColumn('sort_order')
                                                    ->columns(2)
                                                    ->defaultItems(0)
                                                    ->addActionLabel('Add colour')
                                                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                                    ->schema([
                                                        TextInput::make('name')
                                                            ->required()
                                                            ->distinct()
                                                            ->maxLength(255),
                                                        ColorPicker::make('hex')
                                                            ->label('Colour')
                                                            ->format('hex')
                                                            ->required(),
                                                    ]),
                                            ]),
                                        Section::make('Specifications')
                                            ->schema([
                                                Repeater::make('specifications')
                                                    ->relationship()
                                                    ->orderColumn('sort_order')
                                                    ->columns(2)
                                                    ->defaultItems(0)
                                                    ->collapsed()
                                                    ->addActionLabel('Add specification')
                                                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                                                    ->schema([
                                                        TextInput::make('label')
                                                            ->required()
                                                            ->distinct()
                                                            ->maxLength(255),
                                                        Textarea::make('value')
                                                            ->rows(2)
                                                            ->maxLength(255)
                                                            ->required()
                                                            ->columnSpanFull(),
                                                    ]),
                                            ]),
                                    ]),

                            ]),
                        Grid::make(1)
                            ->columnSpan(1)
                            ->schema([
                                Section::make('Publishing')
                                    ->description('Control how this product appears across the storefront.')
                                    ->schema([
                                        Toggle::make('is_active')
                                            ->label('Active')
                                            ->default(true),
                                        Toggle::make('is_bestseller')
                                            ->label('Bestseller'),
                                        Toggle::make('is_new_arrival')
                                            ->label('New arrival'),
                                    ]),
                                Section::make('Storefront rating')
                                    ->description('Calculated from approved reviews; approve or reject reviews to change it.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('rating')
                                            ->disabled()
                                            ->dehydrated(false),
                                        TextInput::make('review_count')
                                            ->label('Reviews')
                                            ->disabled()
                                            ->dehydrated(false),
                                    ]),
                                Section::make('Collections')
                                    ->description('Curated groups this product belongs to.')
                                    ->schema([
                                        Select::make('collections')
                                            ->relationship('collections', 'name')
                                            ->multiple()
                                            ->searchable()
                                            ->preload(),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
