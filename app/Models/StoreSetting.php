<?php

namespace App\Models;

use App\Services\CurrencyConverter;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'usd_to_npr_rate',
    'brand_name',
    'etsy_shop_name',
    'tagline',
    'location',
    'support_email',
    'etsy_url',
    'etsy_shop_url',
    'instagram_url',
    'facebook_url',
    'hero_kicker',
    'hero_title',
    'hero_subtitle',
    'hero_primary_cta_label',
    'hero_primary_cta_link',
    'hero_secondary_cta_label',
    'hero_secondary_cta_link',
    'hero_image',
    'workshop_image',
    'logo_path',
    'promo_banner_headline',
    'promo_announcement_date',
    'promo_announcement_title',
    'promo_announcement_text',
    'promo_shipping_highlight',
    'about_headline',
    'about_location_label',
    'about_story_paragraphs',
    'metric_rating',
    'metric_review_count',
    'metric_sales_count',
    'metric_admirers_count',
    'metric_on_etsy_since',
    'metric_tenure_label',
    'metric_total_listings_count',
])]
class StoreSetting extends Model
{
    /**
     * The single rate row is created with this value the first time settings
     * are read. It is the only place the initial 135 default lives.
     */
    public const DEFAULT_USD_TO_NPR_RATE = 135;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'usd_to_npr_rate' => 'decimal:4',
            'promo_announcement_date' => 'date',
            'about_story_paragraphs' => 'array',
            'metric_rating' => 'decimal:1',
            'metric_review_count' => 'integer',
            'metric_sales_count' => 'integer',
            'metric_admirers_count' => 'integer',
            'metric_total_listings_count' => 'integer',
        ];
    }

    /**
     * The settings are stored as a single row so there is no key lookup.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'usd_to_npr_rate' => self::DEFAULT_USD_TO_NPR_RATE,
        ]);
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            app(CurrencyConverter::class)->forgetRate();
        });
    }
}
