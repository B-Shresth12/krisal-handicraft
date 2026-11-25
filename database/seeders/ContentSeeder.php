<?php

namespace Database\Seeders;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductionPartner;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use JsonException;

class ContentSeeder extends Seeder
{
    /**
     * Seed the storefront content (settings, team and production partners).
     *
     * @throws JsonException
     */
    public function run(): void
    {
        $data = json_decode(
            File::get(database_path('seeders/data/content.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        DB::transaction(function () use ($data): void {
            $this->seedSettings($data['store_settings']);
            $this->seedTeam($data['team_members'] ?? []);
            $this->seedPartners($data['production_partners'] ?? []);
            $this->seedShippingZones($data['shipping_zones'] ?? []);
            $this->seedCoupons($data['coupons'] ?? []);
            $this->seedReviews($data['reviews'] ?? []);
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedSettings(array $row): void
    {
        $setting = StoreSetting::current();

        $setting->update([
            'brand_name' => $row['brand_name'] ?? null,
            'etsy_shop_name' => $row['etsy_shop_name'] ?? null,
            'tagline' => $row['tagline'] ?? null,
            'location' => $row['location'] ?? null,
            'support_email' => $row['support_email'] ?? null,
            'etsy_url' => $row['etsy_url'] ?? null,
            'etsy_shop_url' => $row['etsy_shop_url'] ?? null,
            'instagram_url' => $row['instagram_url'] ?? null,
            'facebook_url' => $row['facebook_url'] ?? null,
            'hero_kicker' => $row['hero_kicker'] ?? null,
            'hero_title' => $row['hero_title'] ?? null,
            'hero_subtitle' => $row['hero_subtitle'] ?? null,
            'hero_primary_cta_label' => $row['hero_primary_cta_label'] ?? null,
            'hero_primary_cta_link' => $row['hero_primary_cta_link'] ?? null,
            'hero_secondary_cta_label' => $row['hero_secondary_cta_label'] ?? null,
            'hero_secondary_cta_link' => $row['hero_secondary_cta_link'] ?? null,
            'hero_image' => $this->copyNamedImage($row['hero_image'] ?? null),
            'workshop_image' => $this->copyNamedImage($row['workshop_image'] ?? null),
            'logo_path' => $this->copyNamedImage($row['logo_path'] ?? null),
            'promo_banner_headline' => $row['promo_banner_headline'] ?? null,
            'promo_announcement_date' => $row['promo_announcement_date'] ?? null,
            'promo_announcement_title' => $row['promo_announcement_title'] ?? null,
            'promo_announcement_text' => $row['promo_announcement_text'] ?? null,
            'promo_shipping_highlight' => $row['promo_shipping_highlight'] ?? null,
            'about_headline' => $row['about_headline'] ?? null,
            'about_location_label' => $row['about_location_label'] ?? null,
            'about_story_paragraphs' => $row['about_story_paragraphs'] ?? [],
            'metric_rating' => $row['metric_rating'] ?? null,
            'metric_review_count' => $row['metric_review_count'] ?? null,
            'metric_sales_count' => $row['metric_sales_count'] ?? null,
            'metric_admirers_count' => $row['metric_admirers_count'] ?? null,
            'metric_on_etsy_since' => $row['metric_on_etsy_since'] ?? null,
            'metric_tenure_label' => $row['metric_tenure_label'] ?? null,
            'metric_total_listings_count' => $row['metric_total_listings_count'] ?? null,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function seedTeam(array $rows): void
    {
        foreach ($rows as $row) {
            TeamMember::updateOrCreate(
                ['name' => $row['name']],
                [
                    'role' => $row['role'] ?? null,
                    'bio' => $row['bio'] ?? null,
                    'sort_order' => $row['sort_order'] ?? 0,
                    'is_active' => $row['is_active'] ?? true,
                ],
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function seedPartners(array $rows): void
    {
        foreach ($rows as $row) {
            ProductionPartner::updateOrCreate(
                ['name' => $row['name']],
                [
                    'location' => $row['location'] ?? null,
                    'description' => $row['description'] ?? null,
                    'sort_order' => $row['sort_order'] ?? 0,
                    'is_active' => $row['is_active'] ?? true,
                ],
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function seedShippingZones(array $rows): void
    {
        foreach ($rows as $row) {
            $zone = ShippingZone::updateOrCreate(
                ['name' => $row['name']],
                [
                    'is_worldwide' => $row['is_worldwide'] ?? false,
                    'countries' => $row['countries'] ?? [],
                    'sort_order' => $row['sort_order'] ?? 0,
                    'is_active' => $row['is_active'] ?? true,
                ],
            );

            foreach ($row['methods'] ?? [] as $method) {
                ShippingMethod::updateOrCreate(
                    [
                        'shipping_zone_id' => $zone->id,
                        'code' => $method['code'],
                    ],
                    [
                        'name' => $method['name'],
                        'delivery_time' => $method['delivery_time'] ?? null,
                        'price' => $method['price'],
                        'price_npr' => $method['price_npr'] ?? null,
                        'free_threshold' => $method['free_threshold'] ?? null,
                        'free_threshold_npr' => $method['free_threshold_npr'] ?? null,
                        'sort_order' => $method['sort_order'] ?? 0,
                        'is_active' => $method['is_active'] ?? true,
                    ],
                );
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function seedCoupons(array $rows): void
    {
        foreach ($rows as $row) {
            Coupon::updateOrCreate(
                ['code' => strtoupper($row['code'])],
                [
                    'description' => $row['description'] ?? null,
                    'type' => $row['type'],
                    'value' => $row['value'],
                    'value_npr' => $row['value_npr'] ?? null,
                    'min_subtotal' => $row['min_subtotal'] ?? null,
                    'min_subtotal_npr' => $row['min_subtotal_npr'] ?? null,
                    'max_uses' => $row['max_uses'] ?? null,
                    'max_uses_per_email' => $row['max_uses_per_email'] ?? null,
                    'starts_at' => $row['starts_at'] ?? null,
                    'expires_at' => $row['expires_at'] ?? null,
                    'is_active' => $row['is_active'] ?? true,
                ],
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function seedReviews(array $rows): void
    {
        foreach ($rows as $row) {
            Review::updateOrCreate(
                ['source_ref' => $row['source_ref']],
                [
                    'product_id' => Product::query()
                        ->where('public_id', $row['product_public_id'] ?? null)
                        ->value('id'),
                    'product_title' => $row['product_title'] ?? null,
                    'product_public_id' => $row['product_public_id'] ?? null,
                    'author_name' => $row['author_name'],
                    'rating' => $row['rating'],
                    'comment' => $row['comment'] ?? null,
                    'reviewed_at' => $row['reviewed_at'] ?? null,
                    'status' => $row['status'] ?? 'pending',
                    'source' => $row['source'] ?? null,
                    'is_featured' => $row['is_featured'] ?? false,
                    'sort_order' => $row['sort_order'] ?? 0,
                ],
            );
        }
    }

    /**
     * Copy a bundled image into the public disk and return its stored path.
     */
    private function copyNamedImage(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $filename = basename($value);
        $source = database_path('seeders/data/images/'.$filename);

        if (! File::exists($source)) {
            return null;
        }

        $path = 'branding/'.$filename;

        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, File::get($source));
        }

        return $path;
    }
}
