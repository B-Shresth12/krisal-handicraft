<?php

namespace App\Filament\Pages;

use App\Models\StoreSetting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class StoreSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 10;

    protected static ?string $title = 'Store settings';

    protected static ?string $slug = 'store-settings';

    protected string $view = 'filament.pages.store-settings';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $setting = StoreSetting::current();

        $this->form->fill($this->formData($setting));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Store settings')
                    ->vertical()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('General')
                            ->icon(Heroicon::OutlinedBuildingStorefront)
                            ->columns(2)
                            ->schema([
                                TextInput::make('brand_name')
                                    ->label('Brand name')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Krisal Handicraft'),
                                TextInput::make('tagline')
                                    ->maxLength(255)
                                    ->columnSpanFull()
                                    ->placeholder('Handmade in the Himalayas, Made for Your Peace'),
                                TextInput::make('location')
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedMapPin)
                                    ->placeholder('Kathmandu, Bagmati Province, Nepal'),
                                TextInput::make('support_email')
                                    ->label('Support email')
                                    ->email()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedEnvelope)
                                    ->placeholder('support@krisalhandicraft.com'),
                                FileUpload::make('logo_path')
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

                        Tab::make('Hero')
                            ->icon(Heroicon::OutlinedPhoto)
                            ->columns(2)
                            ->schema([
                                TextInput::make('hero_kicker')
                                    ->label('Kicker')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                TextInput::make('hero_title')
                                    ->label('Title')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                Textarea::make('hero_subtitle')
                                    ->label('Subtitle')
                                    ->rows(3)
                                    ->columnSpanFull(),
                                TextInput::make('hero_primary_cta_label')
                                    ->label('Primary button label')
                                    ->maxLength(255)
                                    ->placeholder('Shop Collection'),
                                TextInput::make('hero_primary_cta_link')
                                    ->label('Primary button link')
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedLink)
                                    ->placeholder('/shop'),
                                TextInput::make('hero_secondary_cta_label')
                                    ->label('Secondary button label')
                                    ->maxLength(255)
                                    ->placeholder('Explore Chakra Sets'),
                                TextInput::make('hero_secondary_cta_link')
                                    ->label('Secondary button link')
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedLink)
                                    ->placeholder('/shop?category=chakra-set'),
                                FileUpload::make('hero_image')
                                    ->label('Hero image')
                                    ->image()
                                    ->disk('public')
                                    ->directory('branding')
                                    ->maxSize(10240)
                                    ->imageResizeTargetWidth(2000)
                                    ->imageResizeMode('contain')
                                    ->imageResizeUpscale(false),
                                FileUpload::make('workshop_image')
                                    ->label('Workshop image')
                                    ->image()
                                    ->disk('public')
                                    ->directory('branding')
                                    ->maxSize(10240)
                                    ->imageResizeTargetWidth(2000)
                                    ->imageResizeMode('contain')
                                    ->imageResizeUpscale(false),
                            ]),

                        Tab::make('Promotion')
                            ->icon(Heroicon::OutlinedMegaphone)
                            ->columns(2)
                            ->schema([
                                TextInput::make('promo_banner_headline')
                                    ->label('Banner headline')
                                    ->maxLength(255)
                                    ->columnSpanFull()
                                    ->placeholder('30% Off · Free Worldwide Delivery'),
                                DatePicker::make('promo_announcement_date')
                                    ->label('Announcement date')
                                    ->native(false),
                                TextInput::make('promo_announcement_title')
                                    ->label('Announcement title')
                                    ->maxLength(255)
                                    ->placeholder('Grab the Discount Now'),
                                Textarea::make('promo_announcement_text')
                                    ->label('Announcement text')
                                    ->rows(4)
                                    ->columnSpanFull(),
                                TextInput::make('promo_shipping_highlight')
                                    ->label('Shipping highlight')
                                    ->maxLength(255)
                                    ->columnSpanFull()
                                    ->placeholder('Free delivery available across listed items'),
                            ]),

                        Tab::make('About')
                            ->icon(Heroicon::OutlinedBookOpen)
                            ->columns(2)
                            ->schema([
                                TextInput::make('about_headline')
                                    ->label('About headline')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                TextInput::make('about_location_label')
                                    ->label('Location label')
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedMapPin),
                                Section::make('Story paragraphs')
                                    ->description('Each row is one paragraph on the about page. Drag rows to reorder them.')
                                    ->columnSpanFull()
                                    ->schema([
                                        Repeater::make('about_story_paragraphs')
                                            ->hiddenLabel()
                                            ->simple(
                                                Textarea::make('paragraph')
                                                    ->hiddenLabel()
                                                    ->rows(3)
                                                    ->required(),
                                            )
                                            ->reorderable()
                                            ->addActionLabel('Add paragraph')
                                            ->defaultItems(0),
                                    ]),
                            ]),

                        Tab::make('Social links')
                            ->icon(Heroicon::OutlinedGlobeAlt)
                            ->columns(2)
                            ->schema([
                                TextInput::make('instagram_url')
                                    ->label('Instagram URL')
                                    ->url()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedLink),
                                TextInput::make('facebook_url')
                                    ->label('Facebook URL')
                                    ->url()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedLink),
                            ]),

                        Tab::make('Metrics')
                            ->icon(Heroicon::OutlinedChartBar)
                            ->columns(3)
                            ->schema([
                                TextInput::make('metric_rating')
                                    ->label('Average rating')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(5)
                                    ->step(0.1),
                                TextInput::make('metric_review_count')
                                    ->label('Review count')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0),
                                TextInput::make('metric_sales_count')
                                    ->label('Sales count')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0),
                                TextInput::make('metric_admirers_count')
                                    ->label('Admirers count')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0),
                                TextInput::make('metric_tenure_label')
                                    ->label('Tenure label')
                                    ->maxLength(255)
                                    ->placeholder('Crafting since 1995'),
                                TextInput::make('metric_total_listings_count')
                                    ->label('Total listings')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0),
                            ]),
                    ]),
                Actions::make([
                    Action::make('save')
                        ->label('Save settings')
                        ->icon(Heroicon::OutlinedCheck)
                        ->submit('save')
                        ->keyBindings(['mod+s']),
                ])
                    ->alignment(Alignment::End)
                    ->sticky(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $setting = StoreSetting::current();
        $data['about_story_paragraphs'] = collect($data['about_story_paragraphs'] ?? [])
            ->filter(fn (mixed $paragraph): bool => filled($paragraph))
            ->values()
            ->all();

        $setting->update($data);

        Notification::make()
            ->success()
            ->title('Store settings saved')
            ->send();

        $this->form->fill($this->formData($setting->fresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(StoreSetting $setting): array
    {
        $data = $setting->attributesToArray();

        unset($data['id'], $data['created_at'], $data['updated_at']);

        $data['about_story_paragraphs'] = collect($setting->about_story_paragraphs ?? [])
            ->values()
            ->all();

        return $data;
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active;
    }
}
