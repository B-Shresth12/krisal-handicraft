<?php

namespace App\Filament\Pages;

use App\Models\StoreSetting;
use App\Services\CurrencyConverter;
use BackedEnum;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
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
        $this->originalRate = (float) StoreSetting::current()->usd_to_npr_rate;

        $this->form->fill([
            'usd_to_npr_rate' => $this->originalRate,
            'rate_confirmation' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Currency')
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
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $setting = StoreSetting::current();
        $oldRate = (float) $setting->usd_to_npr_rate;
        $newRate = (float) $data['usd_to_npr_rate'];

        $setting->update([
            'usd_to_npr_rate' => $newRate,
        ]);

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

        $this->form->fill([
            'usd_to_npr_rate' => $this->originalRate,
            'rate_confirmation' => false,
        ]);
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

    private function formatRate(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active;
    }
}
