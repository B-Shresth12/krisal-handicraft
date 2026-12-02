<?php

namespace Tests\Concerns;

use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\TeamMember;

/**
 * A realistic catalog for query-count and cache tests: every product has
 * images, colours, sizes, specifications, a category and collections.
 */
trait BuildsCatalog
{
    /**
     * @return \Illuminate\Support\Collection<int, Product>
     */
    protected function buildCatalog(int $products = 10): \Illuminate\Support\Collection
    {
        StoreSetting::current();

        $zone = ShippingZone::factory()->worldwide()->create();
        ShippingMethod::factory()->create(['shipping_zone_id' => $zone->id, 'code' => 'standard', 'price' => 15, 'free_threshold' => 100, 'sort_order' => 1]);
        ShippingMethod::factory()->create(['shipping_zone_id' => $zone->id, 'code' => 'express', 'price' => 35, 'free_threshold' => null, 'sort_order' => 2]);

        $categories = Category::factory()->count(3)->create();
        $collections = Collection::factory()->count(3)->create(['is_active' => true]);

        $built = collect();

        for ($i = 1; $i <= $products; $i++) {
            $product = Product::factory()->create([
                'public_id' => 'p'.$i,
                'category_id' => $categories[$i % 3]->id,
                'stock_quantity' => 50,
                'is_active' => true,
                'sort_order' => $i,
                'is_bestseller' => $i % 2 === 0,
                'is_new_arrival' => $i % 3 === 0,
            ]);

            $product->images()->createMany([
                ['path' => "catalog/p{$i}-1.jpg", 'sort_order' => 1],
                ['path' => "catalog/p{$i}-2.jpg", 'sort_order' => 2],
            ]);
            $product->colors()->createMany([
                ['name' => 'Bronze', 'hex' => '#A87C4F', 'sort_order' => 1],
                ['name' => 'Gold', 'hex' => '#D49A56', 'sort_order' => 2],
            ]);
            $product->sizes()->createMany([
                ['label' => 'Small', 'sort_order' => 1],
                ['label' => 'Large', 'sort_order' => 2],
            ]);
            $product->specifications()->createMany([
                ['label' => 'Origin', 'value' => 'Kathmandu', 'sort_order' => 1],
                ['label' => 'Metal', 'value' => 'Bronze', 'sort_order' => 2],
            ]);
            $product->collections()->attach([$collections[$i % 3]->id, $collections[($i + 1) % 3]->id]);

            Review::factory()->create(['product_id' => $product->id, 'status' => ReviewStatus::Approved, 'rating' => 5, 'is_featured' => $i <= 3]);

            $built->push($product);
        }

        TeamMember::query()->create(['name' => 'Dinesh Ghale', 'role' => 'Owner', 'bio' => 'Founder', 'sort_order' => 1, 'is_active' => true]);

        return $built;
    }
}
