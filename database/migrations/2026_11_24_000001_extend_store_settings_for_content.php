<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the storefront content fields that used to live in the frontend's
     * storeConfig.ts to the single store settings row.
     */
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->string('brand_name')->nullable()->after('id');
            $table->string('etsy_shop_name')->nullable();
            $table->string('tagline')->nullable();
            $table->string('location')->nullable();
            $table->string('support_email')->nullable();
            $table->string('etsy_url')->nullable();
            $table->string('etsy_shop_url')->nullable();
            $table->string('instagram_url')->nullable();
            $table->string('facebook_url')->nullable();

            $table->string('hero_kicker')->nullable();
            $table->string('hero_title')->nullable();
            $table->text('hero_subtitle')->nullable();
            $table->string('hero_primary_cta_label')->nullable();
            $table->string('hero_primary_cta_link')->nullable();
            $table->string('hero_secondary_cta_label')->nullable();
            $table->string('hero_secondary_cta_link')->nullable();
            $table->string('hero_image')->nullable();
            $table->string('workshop_image')->nullable();
            $table->string('logo_path')->nullable();

            $table->string('promo_banner_headline')->nullable();
            $table->date('promo_announcement_date')->nullable();
            $table->string('promo_announcement_title')->nullable();
            $table->text('promo_announcement_text')->nullable();
            $table->string('promo_shipping_highlight')->nullable();

            $table->string('about_headline')->nullable();
            $table->string('about_location_label')->nullable();
            $table->json('about_story_paragraphs')->nullable();

            $table->decimal('metric_rating', 2, 1)->nullable();
            $table->unsignedInteger('metric_review_count')->nullable();
            $table->unsignedInteger('metric_sales_count')->nullable();
            $table->unsignedInteger('metric_admirers_count')->nullable();
            $table->string('metric_on_etsy_since')->nullable();
            $table->string('metric_tenure_label')->nullable();
            $table->unsignedInteger('metric_total_listings_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn([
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
            ]);
        });
    }
};
