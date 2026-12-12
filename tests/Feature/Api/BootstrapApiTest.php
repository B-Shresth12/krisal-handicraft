<?php

namespace Tests\Feature\Api;

use App\Models\ProductionPartner;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BootstrapApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedContent(): void
    {
        StoreSetting::current()->update([
            'brand_name' => 'Krisal Handicraft',
            'tagline' => 'Handmade in the Himalayas, Made for Your Peace',
            'location' => 'Kathmandu, Bagmati Province, Nepal',
            'support_email' => 'support@krisalhandicraft.com',
            'instagram_url' => 'https://instagram.com/krisalhandicraft',
            'facebook_url' => 'https://facebook.com/krisalhandicraft',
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
            'metric_tenure_label' => '30+ years of family craft',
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

    }

    public function test_bootstrap_returns_the_full_storefront_payload(): void
    {
        $this->seedContent();

        $response = $this->getJson('/api/v1/bootstrap')->assertOk();

        $response->assertJsonPath('source', 'LARAVEL_API');
        $response->assertJsonPath('store.brandName', 'Krisal Handicraft');
        $response->assertJsonPath('store.currency', 'USD');
        $response->assertJsonPath('store.metrics.totalListingsCount', 139);
        $response->assertJsonPath('store.promotion.announcementDate', '07 Jan, 2026');
        $response->assertJsonPath('store.brandAssets.logoPath', Storage::disk('public')->url('branding/logo.jpg'));
        $response->assertJsonPath('store.hero.primaryCta.to', '/shop');
        $response->assertJsonPath('store.about.storyParagraphs', ['First paragraph.', 'Second paragraph.']);
        $response->assertJsonPath('store.about.teamMembers.0.name', 'Dinesh Ghale');
        $response->assertJsonPath('store.about.productionPartners.0.name', 'Nepalese Arts & Craft Export');
        $response->assertJsonPath('store.contact.socialLinks.instagram', 'https://instagram.com/krisalhandicraft');
        $response->assertJsonPath('currency.base', 'USD');
        $response->assertJsonMissingPath('currency.usdToNprRate');
        $response->assertJsonPath('currency.detectedCountry', null);
        $response->assertJsonPath('currency.suggested', 'USD');
        $response->assertJsonPath('paymentMethods.0.id', 'cod');
        $response->assertJsonCount(2, 'paymentMethods');
        $response->assertJsonPath('paymentMethods.0.region', 'nepal');
        $response->assertJsonPath('paymentMethods.1.region', 'international');
        $response->assertJsonPath('countries.NP', 'Nepal');

        $payload = $response->json();

        $this->assertSame(
            ['store', 'currency', 'paymentMethods', 'countries', 'source'],
            array_keys($payload),
        );
        $this->assertSame([
            'brandName',
            'tagline',
            'location',
            'currency',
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

    public function test_without_the_country_header_the_client_ip_is_looked_up_and_cached(): void
    {
        $this->seedContent();
        Http::fake(['api.country.is/27.34.16.5' => Http::response(['ip' => '27.34.16.5', 'country' => 'NP'])]);

        foreach ([1, 2] as $_) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '27.34.16.5'])
                ->getJson('/api/v1/bootstrap')
                ->assertOk()
                ->assertJsonPath('currency.detectedCountry', 'NP')
                ->assertJsonPath('currency.suggested', 'NPR');
        }

        Http::assertSentCount(1);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('s-maxage', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_failed_lookup_suggests_usd(): void
    {
        $this->seedContent();
        Http::fake(['*' => Http::response('down', 503)]);

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('currency.detectedCountry', null)
            ->assertJsonPath('currency.suggested', 'USD');

        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->withServerVariables(['REMOTE_ADDR' => '1.1.1.1'])
            ->getJson('/api/v1/currency')
            ->assertOk()
            ->assertJsonPath('suggested', 'USD');
    }

    public function test_local_ips_use_the_configured_dev_country_and_skip_the_lookup(): void
    {
        $this->seedContent();
        Http::fake();

        $this->getJson('/api/v1/bootstrap')->assertJsonPath('currency.suggested', 'USD');

        config(['shop.geoip.local_country' => 'np']);
        $this->getJson('/api/v1/bootstrap')->assertJsonPath('currency.suggested', 'NPR');

        Http::assertNothingSent();
    }

    public function test_the_country_header_wins_over_the_lookup(): void
    {
        $this->seedContent();
        Http::fake();

        $this->withServerVariables(['REMOTE_ADDR' => '27.34.16.5'])
            ->getJson('/api/v1/bootstrap', ['CF-IPCountry' => 'US'])
            ->assertJsonPath('currency.suggested', 'USD');

        Http::assertNothingSent();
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
        $this->assertArrayNotHasKey('shippingMethods', $payload);
        $this->assertCount(2, $payload['paymentMethods']);
    }
}
