<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'brand_name',
    'tagline',
    'location',
    'support_email',
    'phone_numbers',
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
    'metric_tenure_label',
    'metric_total_listings_count',
])]
class StoreSetting extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'promo_announcement_date' => 'date',
            'phone_numbers' => 'array',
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
        return static::query()->firstOrCreate();
    }
}
