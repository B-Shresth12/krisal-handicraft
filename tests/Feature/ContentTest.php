<?php

namespace Tests\Feature;

use App\Filament\Pages\StoreSettings;
use App\Filament\Resources\ProductionPartners\Pages\CreateProductionPartner;
use App\Filament\Resources\ProductionPartners\Pages\ListProductionPartners;
use App\Filament\Resources\TeamMembers\Pages\CreateTeamMember;
use App\Filament\Resources\TeamMembers\Pages\ListTeamMembers;
use App\Models\ProductionPartner;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs(User::factory()->create(['is_active' => true]));
    }

    public function test_each_settings_tab_can_be_saved(): void
    {
        Livewire::test(StoreSettings::class)
            ->fillForm([
                'brand_name' => 'Krisal Handicraft',
                'etsy_shop_name' => 'FullMoonChakra',
                'tagline' => 'Handmade in the Himalayas',
                'location' => 'Kathmandu, Nepal',
                'support_email' => 'support@example.com',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(StoreSettings::class)
            ->fillForm([
                'hero_kicker' => 'Kathmandu, Nepal',
                'hero_title' => 'Handmade for your peace',
                'hero_subtitle' => 'Singing bowls and gongs.',
                'hero_primary_cta_label' => 'Shop',
                'hero_primary_cta_link' => '/shop',
                'hero_secondary_cta_label' => 'Chakra sets',
                'hero_secondary_cta_link' => '/shop?category=chakra-set',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(StoreSettings::class)
            ->fillForm([
                'promo_banner_headline' => '30% Off',
                'promo_announcement_date' => '2026-01-07',
                'promo_announcement_title' => 'Grab it now',
                'promo_announcement_text' => 'Handcrafted in Nepal.',
                'promo_shipping_highlight' => 'Free delivery',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(StoreSettings::class)
            ->fillForm([
                'about_headline' => 'Our story',
                'about_location_label' => 'Kathmandu, Nepal',
                'about_story_paragraphs' => [
                    ['paragraph' => 'First paragraph.'],
                    ['paragraph' => 'Second paragraph.'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(StoreSettings::class)
            ->fillForm([
                'etsy_url' => 'https://example.com/etsy',
                'etsy_shop_url' => 'https://example.com/shop',
                'instagram_url' => 'https://instagram.com/example',
                'facebook_url' => 'https://facebook.com/example',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(StoreSettings::class)
            ->fillForm([
                'metric_rating' => 4.5,
                'metric_review_count' => 12,
                'metric_sales_count' => 27,
                'metric_admirers_count' => 43,
                'metric_on_etsy_since' => '2026',
                'metric_tenure_label' => '10 months on Etsy',
                'metric_total_listings_count' => 139,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(StoreSettings::class)
            ->fillForm(['usd_to_npr_rate' => 140])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = StoreSetting::current();

        $this->assertSame('Krisal Handicraft', $setting->brand_name);
        $this->assertSame('Handmade for your peace', $setting->hero_title);
        $this->assertSame('2026-01-07', $setting->promo_announcement_date->toDateString());
        $this->assertSame(['First paragraph.', 'Second paragraph.'], $setting->about_story_paragraphs);
        $this->assertSame('https://instagram.com/example', $setting->instagram_url);
        $this->assertSame(139, $setting->metric_total_listings_count);
        $this->assertEquals(140, (float) $setting->usd_to_npr_rate);
    }

    public function test_branding_images_can_be_uploaded_from_the_settings_page(): void
    {
        Storage::fake('public');

        Livewire::test(StoreSettings::class)
            ->fillForm([
                'brand_name' => 'Krisal Handicraft',
                'logo_path' => UploadedFile::fake()->image('logo.jpg'),
                'hero_image' => UploadedFile::fake()->image('hero.jpg'),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = StoreSetting::current();

        $this->assertStringStartsWith('branding/', $setting->logo_path);
        $this->assertStringStartsWith('branding/', $setting->hero_image);
        Storage::disk('public')->assertExists($setting->logo_path);
        Storage::disk('public')->assertExists($setting->hero_image);
    }

    public function test_team_member_can_be_created_and_reordered(): void
    {
        Livewire::test(CreateTeamMember::class)
            ->fillForm([
                'name' => 'Dinesh Ghale',
                'role' => 'Owner',
                'bio' => 'Founder of Krisal Handicraft.',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $first = TeamMember::where('name', 'Dinesh Ghale')->firstOrFail();

        $second = TeamMember::create([
            'name' => 'Kushal Magar',
            'role' => 'Marketer',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        Livewire::test(ListTeamMembers::class)
            ->call('reorderTable', [$second->id, $first->id]);

        $this->assertSame(1, $second->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);
    }

    public function test_production_partner_can_be_created_and_reordered(): void
    {
        Livewire::test(CreateProductionPartner::class)
            ->fillForm([
                'name' => 'Seven Chakra Handicraft',
                'location' => 'Kathmandu, Nepal',
                'description' => 'Matched chakra sets.',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $first = ProductionPartner::where('name', 'Seven Chakra Handicraft')->firstOrFail();

        $second = ProductionPartner::create([
            'name' => 'Nepalese Arts & Craft Export',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        Livewire::test(ListProductionPartners::class)
            ->call('reorderTable', [$second->id, $first->id]);

        $this->assertSame(1, $second->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);
    }

    public function test_content_seeder_is_idempotent(): void
    {
        Storage::fake('public');

        $this->seed(ContentSeeder::class);

        $setting = StoreSetting::current();

        $this->assertSame('Krisal Handicraft', $setting->brand_name);
        $this->assertSame('branding/hero_singing_bowl_1794811478741.jpg', $setting->hero_image);
        $this->assertSame('branding/Krisal-Handicraft-11_17ced515.jpg', $setting->logo_path);
        $this->assertCount(4, $setting->about_story_paragraphs);
        $this->assertSame(4, TeamMember::count());
        $this->assertSame(2, ProductionPartner::count());
        Storage::disk('public')->assertExists($setting->hero_image);
        Storage::disk('public')->assertExists($setting->logo_path);

        $this->seed(ContentSeeder::class);

        $this->assertSame(1, StoreSetting::count());
        $this->assertSame(4, TeamMember::count());
        $this->assertSame(2, ProductionPartner::count());
    }

    public function test_content_pages_load(): void
    {
        $this->get('/admin/team-members')->assertOk();
        $this->get('/admin/production-partners')->assertOk();
        $this->get('/admin/store-settings')->assertOk();
    }
}
