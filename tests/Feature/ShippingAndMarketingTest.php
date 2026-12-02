<?php

namespace Tests\Feature;

use App\Enums\CouponType;
use App\Enums\ReviewSource;
use App\Enums\ReviewStatus;
use App\Enums\SubscriberSource;
use App\Enums\SubscriberStatus;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\NewsletterSubscribers\Pages\CreateNewsletterSubscriber;
use App\Filament\Resources\NewsletterSubscribers\Pages\ListNewsletterSubscribers;
use App\Filament\Resources\Reviews\Pages\CreateReview;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\ShippingZones\Pages\CreateShippingZone;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\Product;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\User;
use App\Services\CurrencyConverter;
use Database\Seeders\ContentSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShippingAndMarketingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_shipping_zone_with_methods_can_be_created(): void
    {
        Livewire::test(CreateShippingZone::class)
            ->fillForm([
                'name' => 'Worldwide',
                'is_worldwide' => true,
                'is_active' => true,
                'methods' => [
                    [
                        'code' => 'standard',
                        'name' => 'Standard Worldwide Courier',
                        'delivery_time' => '5–9 Business Days',
                        'price' => 15,
                        'price_npr' => null,
                        'free_threshold' => 100,
                        'free_threshold_npr' => null,
                        'is_active' => true,
                    ],
                    [
                        'code' => 'express',
                        'name' => 'DHL Express Priority Air',
                        'delivery_time' => '3–5 Business Days',
                        'price' => 35,
                        'price_npr' => 5000,
                        'free_threshold' => null,
                        'free_threshold_npr' => null,
                        'is_active' => true,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $zone = ShippingZone::where('name', 'Worldwide')->firstOrFail();

        $this->assertTrue($zone->is_worldwide);
        $this->assertSame(2, $zone->methods()->count());

        $standard = $zone->methods()->where('code', 'standard')->firstOrFail();
        $express = $zone->methods()->where('code', 'express')->firstOrFail();

        $this->assertSame((int) app(CurrencyConverter::class)->usdToNpr(15), $standard->effective_price_npr);
        $this->assertSame((int) app(CurrencyConverter::class)->usdToNpr(100), $standard->effective_free_threshold_npr);
        $this->assertSame(5000, $express->effective_price_npr);
        $this->assertNull($express->effective_free_threshold_npr);
    }

    public function test_only_one_active_worldwide_zone_is_allowed(): void
    {
        ShippingZone::factory()->worldwide()->create(['is_active' => true]);

        Livewire::test(CreateShippingZone::class)
            ->fillForm([
                'name' => 'Second worldwide',
                'is_worldwide' => true,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['is_worldwide']);

        $this->assertSame(1, ShippingZone::where('is_worldwide', true)->count());

        Livewire::test(CreateShippingZone::class)
            ->fillForm([
                'name' => 'Inactive worldwide',
                'is_worldwide' => true,
                'is_active' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, ShippingZone::where('is_worldwide', true)->count());
    }

    public function test_shipping_zone_requires_countries_when_not_worldwide(): void
    {
        Livewire::test(CreateShippingZone::class)
            ->fillForm([
                'name' => 'Europe',
                'is_worldwide' => false,
                'is_active' => true,
                'countries' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['countries']);
    }

    public function test_coupon_helpers_handle_percent_and_fixed_discounts(): void
    {
        $percent = Coupon::factory()->create([
            'code' => 'PERCENT10',
            'type' => CouponType::Percent,
            'value' => 10,
            'min_subtotal' => 100,
        ]);

        $this->assertSame('20.00', $percent->discountFor(200));
        $this->assertSame('10.00', $percent->discountFor(100));
        $this->assertSame('0.00', $percent->discountFor(0));
        $this->assertTrue($percent->meetsMinimum(100));
        $this->assertFalse($percent->meetsMinimum(99.99));
        $this->assertNull($percent->effective_value_npr);
        $this->assertTrue($percent->isCurrentlyValid());

        $fixed = Coupon::factory()->fixed(50)->create([
            'code' => 'SAVE50',
            'value_npr' => 7000,
        ]);

        $this->assertSame('50.00', $fixed->discountFor(200));
        $this->assertSame('30.00', $fixed->discountFor(30));
        $this->assertSame(7000, $fixed->effective_value_npr);
        $this->assertTrue($fixed->hasValueNprOverride());

        $auto = Coupon::factory()->fixed(50)->create(['code' => 'AUTO50']);

        $this->assertSame((int) app(CurrencyConverter::class)->usdToNpr(50), $auto->effective_value_npr);
    }

    public function test_coupon_validity_states(): void
    {
        $this->assertSame('active', Coupon::factory()->create()->validityState());

        $this->assertSame('disabled', Coupon::factory()->create(['is_active' => false])->validityState());
        $this->assertSame('expired', Coupon::factory()->expired()->create()->validityState());
        $this->assertSame('scheduled', Coupon::factory()->create(['starts_at' => now()->addWeek()])->validityState());
        $this->assertSame('exhausted', Coupon::factory()->create(['max_uses' => 2, 'used_count' => 2])->validityState());

        $this->assertFalse(Coupon::factory()->expired()->create()->isCurrentlyValid());
        $this->assertFalse(Coupon::factory()->create(['is_active' => false])->isCurrentlyValid());
        $this->assertTrue(Coupon::factory()->create(['starts_at' => now()->subDay(), 'expires_at' => now()->addDay()])->isCurrentlyValid());
    }

    public function test_coupon_can_be_created_from_the_admin_and_code_is_uppercased(): void
    {
        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => ' save10 ',
                'type' => CouponType::Fixed->value,
                'value' => 50,
                'value_npr' => 7000,
                'min_subtotal' => 100,
                'min_subtotal_npr' => null,
                'max_uses' => 100,
                'max_uses_per_email' => 1,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $coupon = Coupon::where('code', 'SAVE10')->firstOrFail();

        $this->assertSame(CouponType::Fixed, $coupon->type);
        $this->assertSame(7000, $coupon->effective_value_npr);
        $this->assertSame(100, $coupon->max_uses);
        $this->assertSame(1, $coupon->max_uses_per_email);
    }

    public function test_percent_coupon_value_must_not_exceed_one_hundred(): void
    {
        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'TOOBIG',
                'type' => CouponType::Percent->value,
                'value' => 150,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['value']);
    }

    public function test_expiry_must_not_be_before_the_start_date(): void
    {
        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'BACKWARDS',
                'type' => CouponType::Percent->value,
                'value' => 10,
                'starts_at' => '2026-06-10',
                'expires_at' => '2026-06-01',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['expires_at']);
    }

    public function test_review_can_be_created_from_the_admin(): void
    {
        Livewire::test(CreateReview::class)
            ->fillForm([
                'author_name' => 'Jane',
                'rating' => 5,
                'comment' => 'Beautiful sound.',
                'reviewed_at' => '2026-11-06',
                'status' => ReviewStatus::Approved->value,
                'source' => ReviewSource::Imported->value,
                'is_featured' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $review = Review::where('author_name', 'Jane')->firstOrFail();

        $this->assertSame(5, $review->rating);
        $this->assertSame(ReviewStatus::Approved, $review->status);
        $this->assertSame(ReviewSource::Imported, $review->source);
        $this->assertTrue($review->is_featured);
    }

    public function test_approving_a_review_does_not_recompute_product_rating(): void
    {
        $product = Product::factory()->create(['rating' => 4.8, 'review_count' => 99]);
        $review = Review::factory()->pending()->forProduct($product)->create();

        $this->assertSame(ReviewStatus::Pending, $review->status);

        Livewire::test(ListReviews::class)
            ->callTableAction('approve', $review);

        $product->refresh();

        $this->assertSame(ReviewStatus::Approved, $review->fresh()->status);
        $this->assertSame('4.8', $product->rating);
        $this->assertSame(99, $product->review_count);
    }

    public function test_review_scopes_filter_by_status_and_featured(): void
    {
        Review::factory()->create(['status' => ReviewStatus::Approved, 'is_featured' => true]);
        Review::factory()->pending()->create();
        Review::factory()->create(['status' => ReviewStatus::Rejected]);

        $this->assertSame(1, Review::approved()->count());
        $this->assertSame(1, Review::featured()->count());
    }

    public function test_newsletter_email_is_lowercased_and_subscription_can_be_toggled(): void
    {
        Livewire::test(CreateNewsletterSubscriber::class)
            ->fillForm([
                'email' => 'Test@Example.COM',
                'name' => 'Test Person',
                'status' => SubscriberStatus::Subscribed->value,
                'source' => SubscriberSource::Footer->value,
                'subscribed_at' => now(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $subscriber = NewsletterSubscriber::firstOrFail();

        $this->assertSame('test@example.com', $subscriber->email);
        $this->assertSame(SubscriberSource::Footer, $subscriber->source);

        Livewire::test(ListNewsletterSubscribers::class)
            ->callTableAction('unsubscribe', $subscriber);

        $subscriber->refresh();

        $this->assertSame(SubscriberStatus::Unsubscribed, $subscriber->status);
        $this->assertNotNull($subscriber->unsubscribed_at);

        Livewire::test(ListNewsletterSubscribers::class)
            ->callTableAction('resubscribe', $subscriber);

        $subscriber->refresh();

        $this->assertSame(SubscriberStatus::Subscribed, $subscriber->status);
        $this->assertNull($subscriber->unsubscribed_at);
    }

    public function test_newsletter_subscribers_can_be_exported_as_csv(): void
    {
        NewsletterSubscriber::factory()->create(['email' => 'export@example.com']);

        Livewire::test(ListNewsletterSubscribers::class)
            ->callAction('export')
            ->assertFileDownloaded();
    }

    public function test_content_seeder_seeds_phase_two_records_idempotently(): void
    {
        $this->seed(ContentSeeder::class);

        $this->assertSame(4, Coupon::count());
        $this->assertSame(1, ShippingZone::count());
        $this->assertSame(2, ShippingMethod::count());
        $this->assertSame(10, Review::count());

        $this->assertSame(CouponType::Percent, Coupon::where('code', 'KRISAL10')->firstOrFail()->type);
        $this->assertSame(10, Review::approved()->count());

        $this->seed(ContentSeeder::class);

        $this->assertSame(4, Coupon::count());
        $this->assertSame(1, ShippingZone::count());
        $this->assertSame(2, ShippingMethod::count());
        $this->assertSame(10, Review::count());
    }

    public function test_phase_two_pages_load(): void
    {
        $this->get('/admin/shipping-zones')->assertOk();
        $this->get('/admin/coupons')->assertOk();
        $this->get('/admin/reviews')->assertOk();
        $this->get('/admin/newsletter-subscribers')->assertOk();
    }
}
