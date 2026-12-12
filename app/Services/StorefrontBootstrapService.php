<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\ProductionPartner;
use App\Models\Review;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use App\Support\CatalogCache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds the single payload the storefront loads at start-up. The whole body
 * is cached for a minute per detected country and invalidated by the
 * StorefrontCacheObserver whenever content changes.
 */
class StorefrontBootstrapService
{
    public function __construct(
        private readonly CatalogCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(?string $country): array
    {
        $static = $this->cache->data('bootstrap', fn (): array => $this->payload());

        return [
            'store' => $static['store'],
            'currency' => $this->currency($country),
            'paymentMethods' => $static['paymentMethods'],
            // ISO-2 code => name, for the checkout country select.
            'countries' => config('countries'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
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

        // Store-wide rating/count fall back to approved reviews when not set in Store Settings.
        $reviews = Review::query()->approved()->selectRaw('count(*) as total, coalesce(avg(rating), 0) as average')->first();

        return [
            'store' => [
                'brandName' => (string) $settings->brand_name,
                'tagline' => (string) $settings->tagline,
                'location' => (string) $settings->location,
                'currency' => 'USD',
                'metrics' => [
                    'rating' => round((float) ($settings->metric_rating ?? $reviews->average), 1),
                    'reviewCount' => (int) ($settings->metric_review_count ?? $reviews->total),
                    'salesCount' => (int) $settings->metric_sales_count,
                    'admirersCount' => (int) $settings->metric_admirers_count,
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
                    'phones' => array_values($settings->phone_numbers ?? []),
                    'socialLinks' => [
                        'instagram' => (string) $settings->instagram_url,
                        'facebook' => (string) $settings->facebook_url,
                    ],
                ],
            ],
            'paymentMethods' => array_map(
                fn (PaymentMethod $method): array => [
                    'id' => $method->value,
                    'name' => $method->label(),
                    'description' => $method->description(),
                    'region' => $method->region(),
                ],
                PaymentMethod::enabled(),
            ),
        ];
    }

    /**
     * The currency block shared by /bootstrap and /currency.
     *
     * @return array{base: string, detectedCountry: string|null, suggested: string}
     */
    public function currency(?string $country): array
    {
        return [
            'base' => 'USD',
            'detectedCountry' => $country,
            'suggested' => $country === 'NP' ? 'NPR' : 'USD',
        ];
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
