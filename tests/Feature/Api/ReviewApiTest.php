<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_approved_reviews_are_returned_in_sort_order(): void
    {
        Review::factory()->create([
            'author_name' => 'Second',
            'sort_order' => 2,
            'reviewed_at' => '2026-11-06',
            'comment' => 'Good',
            'rating' => 4,
            'product_title' => 'Stored title',
        ]);
        Review::factory()->create(['author_name' => 'First', 'sort_order' => 1]);
        Review::factory()->pending()->create(['author_name' => 'Pending', 'sort_order' => 0]);

        $response = $this->getJson('/api/v1/reviews')->assertOk();

        $response->assertJsonPath('source', 'LARAVEL_API');
        $response->assertJsonPath('reviews.0.author', 'First');
        $response->assertJsonPath('reviews.1.author', 'Second');

        $review = $response->json('reviews.1');

        $this->assertSame(['id', 'author', 'date', 'rating', 'comment', 'productTitle'], array_keys($review));
        $this->assertMatchesRegularExpression('/^rev-\d+$/', $review['id']);
        $this->assertSame('06 Nov, 2026', $review['date']);
        $this->assertSame(4, $review['rating']);
        $this->assertSame('Good', $review['comment']);
        $this->assertSame('Stored title', $review['productTitle']);
    }

    public function test_featured_filter_and_limit(): void
    {
        Review::factory()->create(['is_featured' => true, 'sort_order' => 1]);
        Review::factory()->create(['is_featured' => true, 'sort_order' => 2]);
        Review::factory()->create(['is_featured' => false, 'sort_order' => 3]);

        $response = $this->getJson('/api/v1/reviews?featured=1&limit=1')->assertOk();

        $this->assertCount(1, $response->json('reviews'));

        $this->assertCount(2, $this->getJson('/api/v1/reviews?featured=1')->json('reviews'));
        $this->assertCount(3, $this->getJson('/api/v1/reviews')->json('reviews'));
    }

    public function test_product_title_falls_back_to_the_linked_product_name(): void
    {
        $product = Product::factory()->create(['name' => 'Fallback Product']);

        Review::factory()->create([
            'product_id' => $product->id,
            'product_title' => null,
            'sort_order' => 1,
        ]);

        $this->getJson('/api/v1/reviews')
            ->assertOk()
            ->assertJsonPath('reviews.0.productTitle', 'Fallback Product');
    }
}
