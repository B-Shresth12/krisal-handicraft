<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Http\Resources\Api\ShippingMethodResource;
use App\Models\ProductionPartner;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds the single payload the storefront loads at start-up. The whole body
 * is cached for a minute per detected country and invalidated by the
 * StorefrontCacheObserver whenever content or shipping changes.
 */
class StorefrontBootstrapService
{
    public const CACHE_TTL_SECONDS = 60;

    public const VERSION_KEY = 'api.bootstrap.version';

    public function __construct(private readonly ShippingResolver $shipping) {}

    /**
     * @return array<string, mixed>
     */
    public function build(?string $country): array
    {
        return Cache::remember(
            $this->cacheKey($country),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->payload($country),
        );
    }

    /**
     * Invalidate every cached country variant by moving the version key.
     */
    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, $this->version() + 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?string $country): array
    {
        $settings = StoreSetting::current();

        $team = TeamMember::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $partners = ProductionPartner::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return [
            'store' => [
                'brandName' => (string) $settings->brand_name,
                'etsyShopName' => (string) $settings->etsy_shop_name,
                'tagline' => (string) $settings->tagline,
                'location' => (string) $settings->location,
                'currency' => 'USD',
                'etsyUrl' => (string) $settings->etsy_url,
                'etsyShopUrl' => (string) $settings->etsy_shop_url,
                'metrics' => [
                    'rating' => (float) $settings->metric_rating,
                    'reviewCount' => (int) $settings->metric_review_count,
                    'salesCount' => (int) $settings->metric_sales_count,
                    'admirersCount' => (int) $settings->metric_admirers_count,
                    'onEtsySince' => (string) $settings->metric_on_etsy_since,
                    'tenureLabel' => (string) $settings->metric_tenure_label,
                    'totalListingsCount' => (int) $settings->metric_total_listings_count,
                ],
                'promotion' => [
                    'bannerHeadline' => (string) $settings->promo_banner_headline,
                    'announcementDate' => $settings->promo_announcement_date?->format('d M, Y') ?? '',
                    'announcementTitle' => (string) $settings->promo_announcement_title,
                    'announcementText' => (string) $settings->promo_announcement_text,
                    'shippingHighlight' => (string) $settings->promo_shipping_highlight,
                ],
                'brandAssets' => [
                    'logoPath' => $this->url($settings->logo_path),
                    'heroImage' => $this->url($settings->hero_image),
                    'workshopImage' => $this->url($settings->workshop_image),
                ],
                'hero' => [
                    'kicker' => (string) $settings->hero_kicker,
                    'title' => (string) $settings->hero_title,
                    'subtitle' => (string) $settings->hero_subtitle,
                    'primaryCta' => [
                        'label' => (string) $settings->hero_primary_cta_label,
                        'to' => (string) $settings->hero_primary_cta_link,
                    ],
                    'secondaryCta' => [
                        'label' => (string) $settings->hero_secondary_cta_label,
                        'to' => (string) $settings->hero_secondary_cta_link,
                    ],
                ],
                'about' => [
                    'headline' => (string) $settings->about_headline,
                    'locationLabel' => (string) $settings->about_location_label,
                    'storyParagraphs' => array_values($settings->about_story_paragraphs ?? []),
                    'teamMembers' => $team->map(fn (TeamMember $member): array => [
                        'name' => (string) $member->name,
                        'role' => (string) $member->role,
                        'bio' => (string) $member->bio,
                    ])->all(),
                    'productionPartners' => $partners->map(fn (ProductionPartner $partner): array => [
                        'name' => (string) $partner->name,
                        'location' => (string) $partner->location,
                        'description' => (string) $partner->description,
                    ])->all(),
                ],
                'contact' => [
                    'location' => (string) $settings->location,
                    'email' => (string) $settings->support_email,
                    'etsyShopUrl' => (string) $settings->etsy_shop_url,
                    'socialLinks' => [
                        'instagram' => (string) $settings->instagram_url,
                        'facebook' => (string) $settings->facebook_url,
                    ],
                ],
            ],
            'currency' => $this->currency($country),
            'shippingMethods' => ShippingMethodResource::collection(
                $this->shipping->worldwideMethods(),
            )->resolve(),
            'paymentMethods' => array_map(
                fn (PaymentMethod $method): array => [
                    'id' => $method->value,
                    'name' => $method->label(),
                    'description' => $method->description(),
                ],
                PaymentMethod::cases(),
            ),
        ];
    }

    /**
     * The currency block shared by /bootstrap and /currency.
     *
     * @return array{base: string, usdToNprRate: float, detectedCountry: string|null, suggested: string}
     */
    public function currency(?string $country): array
    {
        return [
            'base' => 'USD',
            'usdToNprRate' => app(CurrencyConverter::class)->rate(),
            'detectedCountry' => $country,
            'suggested' => $country === 'NP' ? 'NPR' : 'USD',
        ];
    }

    private function cacheKey(?string $country): string
    {
        return sprintf('api.bootstrap.%d.%s', $this->version(), $country ?? 'none');
    }

    private function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    private function url(?string $path): string
    {
        if (! filled($path)) {
            return '';
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return Storage::disk('public')->url(ltrim($path, '/'));
    }
}
