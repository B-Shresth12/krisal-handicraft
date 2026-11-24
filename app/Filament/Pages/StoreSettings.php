<?php

namespace App\Filament\Pages;

use App\Models\StoreSetting;
use App\Services\CurrencyConverter;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use UnitEnum;

class StoreSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 100;

    protected static ?string $title = 'Store settings';

    protected static ?string $slug = 'store-settings';

    protected string $view = 'filament.pages.store-settings';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    /**
     * The rate when the page was loaded, used to detect large changes.
     */
    public float $originalRate = 0.0;

    /**
     * A rate change larger than this percentage needs explicit confirmation.
     */
    public const CONFIRMATION_THRESHOLD_PERCENT = 20;

    public function mount(): void
    {
        $setting = StoreSetting::current();

        $this->originalRate = (float) $setting->usd_to_npr_rate;

        $this->form->fill($this->formData($setting));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Store settings')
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
                                TextInput::make('etsy_shop_name')
                                    ->label('Etsy shop name')
                                    ->maxLength(255)
                                    ->placeholder('FullMoonChakra'),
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

                        Tab::make('About & Story')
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

                        Tab::make('Contact & Social')
                            ->icon(Heroicon::OutlinedGlobeAlt)
                            ->columns(2)
                            ->schema([
                                TextInput::make('etsy_url')
                                    ->label('Etsy profile URL')
                                    ->url()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedLink),
                                TextInput::make('etsy_shop_url')
                                    ->label('Etsy shop URL')
                                    ->url()
                                    ->maxLength(255)
                                    ->prefixIcon(Heroicon::OutlinedLink),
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

                        Tab::make('Currency')
                            ->icon(Heroicon::OutlinedCurrencyDollar)
                            ->schema([
                                Section::make('USD to NPR rate')
                                    ->description('USD is the source of truth. NPR amounts that are left blank on a product are converted with this rate.')
                                    ->schema([
                                        TextInput::make('usd_to_npr_rate')
                                            ->label('1 USD = ? NPR')
                                            ->helperText(fn (): string => 'Example: $100 = Rs. '.number_format(
                                                (int) app(CurrencyConverter::class)->usdToNpr(100),
                                            ).' NPR. Allowed range: 1 to 1000.')
                                            ->required()
                                            ->numeric()
                                            ->step(0.0001)
                                            ->minValue(1)
                                            ->maxValue(1000)
                                            ->live(onBlur: true),
                                        Checkbox::make('rate_confirmation')
                                            ->label(fn (Get $get): string => 'I confirm changing the rate by '.$this->rateChangePercent((float) ($get('usd_to_npr_rate') ?? 0)).'% (from '
                                                .$this->formatRate($this->originalRate).' to '.$this->formatRate((float) ($get('usd_to_npr_rate') ?? 0)).').')
                                            ->visible(fn (Get $get): bool => $this->requiresConfirmation((float) ($get('usd_to_npr_rate') ?? 0)))
                                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                                if (! $this->requiresConfirmation((float) ($get('usd_to_npr_rate') ?? 0))) {
                                                    return;
                                                }

                                                if (! $value) {
                                                    $fail('Please confirm this large rate change before saving.');
                                                }
                                            }),
                                    ]),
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
                                TextInput::make('metric_on_etsy_since')
                                    ->label('On Etsy since')
                                    ->maxLength(255)
                                    ->placeholder('2026'),
                                TextInput::make('metric_tenure_label')
                                    ->label('Tenure label')
                                    ->maxLength(255)
                                    ->placeholder('10 months on Etsy'),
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
        $oldRate = (float) $setting->usd_to_npr_rate;
        $newRate = (float) $data['usd_to_npr_rate'];

        unset($data['rate_confirmation']);

        $data['about_story_paragraphs'] = collect($data['about_story_paragraphs'] ?? [])
            ->filter(fn (mixed $paragraph): bool => filled($paragraph))
            ->values()
            ->all();

        $setting->update($data);

        if ($oldRate !== $newRate) {
            Log::info('Store USD to NPR rate changed', [
                'user_id' => auth()->id(),
                'old' => $oldRate,
                'new' => $newRate,
            ]);
        }

        Notification::make()
            ->success()
            ->title('Store settings saved')
            ->send();

        $this->originalRate = (float) $setting->fresh()->usd_to_npr_rate;

        $this->form->fill($this->formData($setting->fresh()));
    }

    public function requiresConfirmation(float $newRate): bool
    {
        if ($this->originalRate <= 0) {
            return false;
        }

        return $this->rateChangePercent($newRate) > self::CONFIRMATION_THRESHOLD_PERCENT;
    }

    public function rateChangePercent(float $newRate): float
    {
        if ($this->originalRate <= 0) {
            return 0.0;
        }

        return round(abs($newRate - $this->originalRate) / $this->originalRate * 100, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(StoreSetting $setting): array
    {
        $data = $setting->attributesToArray();

        unset($data['id'], $data['created_at'], $data['updated_at']);

        $data['usd_to_npr_rate'] = (float) $setting->usd_to_npr_rate;
        $data['rate_confirmation'] = false;
        $data['about_story_paragraphs'] = collect($setting->about_story_paragraphs ?? [])
            ->values()
            ->all();

        return $data;
    }

    private function formatRate(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active;
    }
}
