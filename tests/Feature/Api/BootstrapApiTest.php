<?php

namespace Tests\Feature\Api;

use App\Models\ProductionPartner;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BootstrapApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedContent(): void
    {
        StoreSetting::current()->update([
            'brand_name' => 'Krisal Handicraft',
            'etsy_shop_name' => 'FullMoonChakra',
            'tagline' => 'Handmade in the Himalayas, Made for Your Peace',
            'location' => 'Kathmandu, Bagmati Province, Nepal',
            'support_email' => 'support@krisalhandicraft.com',
            'etsy_url' => 'https://fullmoonchakra.etsy.com',
            'etsy_shop_url' => 'https://www.etsy.com/shop/FullMoonChakra',
            'instagram_url' => 'https://instagram.com/fullmoon',
            'facebook_url' => 'https://facebook.com/fullmoon',
            'hero_kicker' => 'Kathmandu, Nepal',
            'hero_title' => 'Handmade in the Himalayas',
            'hero_subtitle' => 'Authentic Tibetan singing bowls',
            'hero_primary_cta_label' => 'Shop Collection',
            'hero_primary_cta_link' => '/shop',
            'hero_secondary_cta_label' => 'Explore Chakra Sets',
            'hero_secondary_cta_link' => '/shop?category=chakra-set',
            'hero_image' => 'branding/hero.jpg',
            'workshop_image' => 'branding/workshop.jpg',
            'logo_path' => 'branding/logo.jpg',
            'promo_banner_headline' => '30% Off',
            'promo_announcement_date' => '2026-01-07',
            'promo_announcement_title' => 'Grab the Discount Now',
            'promo_announcement_text' => 'All our products are handcrafted.',
            'promo_shipping_highlight' => 'Free delivery available',
            'about_headline' => 'Handmade in the Himalayas',
            'about_location_label' => 'Kathmandu, Nepal',
            'about_story_paragraphs' => ['First paragraph.', 'Second paragraph.'],
            'metric_rating' => 4.5,
            'metric_review_count' => 12,
            'metric_sales_count' => 27,
            'metric_admirers_count' => 43,
            'metric_on_etsy_since' => '2026',
            'metric_tenure_label' => '10 months on Etsy',
            'metric_total_listings_count' => 139,
        ]);

        TeamMember::query()->create([
            'name' => 'Dinesh Ghale',
            'role' => 'Owner',
            'bio' => 'Founder.',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        ProductionPartner::query()->create([
            'name' => 'Nepalese Arts & Craft Export',
            'location' => 'Kathmandu, Nepal',
            'description' => 'Traditional metalwork.',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $zone = ShippingZone::factory()->worldwide()->create(['sort_order' => 1]);

        ShippingMethod::factory()->create([
            'shipping_zone_id' => $zone->id,
            'code' => 'standard',
            'name' => 'Standard Worldwide Courier',
            'delivery_time' => '5-9 Business Days',
            'price' => 15,
            'free_threshold' => 100,
            'sort_order' => 1,
        ]);
    }

    public function test_bootstrap_returns_the_full_storefront_payload(): void
    {
        $this->seedContent();

        $response = $this->getJson('/api/v1/bootstrap')->assertOk();

        $response->assertJsonPath('source', 'LARAVEL_API');
        $response->assertJsonPath('store.brandName', 'Krisal Handicraft');
        $response->assertJsonPath('store.currency', 'USD');
        $response->assertJsonPath('store.metrics.onEtsySince', '2026');
        $response->assertJsonPath('store.metrics.totalListingsCount', 139);
        $response->assertJsonPath('store.promotion.announcementDate', '07 Jan, 2026');
        $response->assertJsonPath('store.brandAssets.logoPath', Storage::disk('public')->url('branding/logo.jpg'));
        $response->assertJsonPath('store.hero.primaryCta.to', '/shop');
        $response->assertJsonPath('store.about.storyParagraphs', ['First paragraph.', 'Second paragraph.']);
        $response->assertJsonPath('store.about.teamMembers.0.name', 'Dinesh Ghale');
        $response->assertJsonPath('store.about.productionPartners.0.name', 'Nepalese Arts & Craft Export');
        $response->assertJsonPath('store.contact.socialLinks.instagram', 'https://instagram.com/fullmoon');
        $response->assertJsonPath('currency.base', 'USD');
        $response->assertJsonPath('currency.usdToNprRate', 135);
        $response->assertJsonPath('currency.detectedCountry', null);
        $response->assertJsonPath('currency.suggested', 'USD');
        $response->assertJsonPath('shippingMethods.0.id', 'standard');
        $response->assertJsonPath('paymentMethods.0.id', 'cod');
        $response->assertJsonPath('paymentMethods.1.id', 'fonepay');
        $response->assertJsonPath('paymentMethods.2.id', 'card');

        $payload = $response->json();

        $this->assertSame(
            ['store', 'currency', 'shippingMethods', 'paymentMethods', 'source'],
            array_keys($payload),
        );
        $this->assertSame([
            'brandName',
            'etsyShopName',
            'tagline',
            'location',
            'currency',
            'etsyUrl',
            'etsyShopUrl',
            'metrics',
            'promotion',
            'brandAssets',
            'hero',
            'about',
            'contact',
        ], array_keys($payload['store']));
        $this->assertSame(
            ['name', 'role', 'bio'],
            array_keys($payload['store']['about']['teamMembers'][0]),
        );
        $this->assertSame(4.5, $payload['store']['metrics']['rating']);
        $this->assertSame(15, $payload['shippingMethods'][0]['price']);
        $this->assertSame(2025, $payload['shippingMethods'][0]['priceNpr']);
        $this->assertSame(13500, $payload['shippingMethods'][0]['freeThresholdNpr']);
    }

    public function test_the_country_header_selects_the_suggested_currency(): void
    {
        $this->seedContent();

        $this->getJson('/api/v1/bootstrap', ['CF-IPCountry' => 'np'])
            ->assertOk()
            ->assertJsonPath('currency.detectedCountry', 'NP')
            ->assertJsonPath('currency.suggested', 'NPR');

        $this->getJson('/api/v1/bootstrap', ['CF-IPCountry' => 'XX'])
            ->assertOk()
            ->assertJsonPath('currency.detectedCountry', null)
            ->assertJsonPath('currency.suggested', 'USD');

        $this->getJson('/api/v1/bootstrap', ['CF-IPCountry' => 'USA'])
            ->assertOk()
            ->assertJsonPath('currency.detectedCountry', null);
    }

    public function test_the_body_is_cached_for_a_minute_and_invalidated_by_a_setting_change(): void
    {
        $this->seedContent();

        $this->getJson('/api/v1/bootstrap')->assertJsonPath('store.brandName', 'Krisal Handicraft');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/bootstrap')->assertOk();
        $this->assertSame([], DB::getQueryLog());

        StoreSetting::current()->update(['brand_name' => 'Updated Brand']);

        $this->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('store.brandName', 'Updated Brand');
    }

    public function test_missing_content_renders_empty_strings_and_zeroes(): void
    {
        $response = $this->getJson('/api/v1/bootstrap')->assertOk();

        $payload = $response->json();

        $this->assertSame('', $payload['store']['brandName']);
        $this->assertSame('', $payload['store']['promotion']['announcementDate']);
        $this->assertSame([], $payload['store']['about']['storyParagraphs']);
        $this->assertSame([], $payload['store']['about']['teamMembers']);
        $this->assertSame([], $payload['store']['about']['productionPartners']);
        $this->assertSame(0, $payload['store']['metrics']['reviewCount']);
        $this->assertSame([], $payload['shippingMethods']);
        $this->assertCount(3, $payload['paymentMethods']);
    }
}
