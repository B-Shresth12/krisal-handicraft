<?php

namespace App\Models;

use App\Enums\StockMovementReason;
use App\Enums\StockStatus;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A size is the sellable variant of a product: it has its own USD price,
 * whole-rupee NPR price and stock. The product's own price and stock columns
 * follow its sizes (Product::syncFromSizes).
 */
#[Fillable(['product_id', 'label', 'price', 'price_npr', 'stock_quantity', 'sort_order'])]
class ProductSize extends Model
{
    protected static function booted(): void
    {
        // Manual stock edits in the admin are logged, as ProductObserver does for products.
        static::updated(function (ProductSize $size): void {
            if (! $size->wasChanged('stock_quantity') || StockService::isObserverSuppressed()) {
                return;
            }

            $after = (int) $size->stock_quantity;

            StockMovement::create([
                'product_id' => $size->product_id,
                'product_size_id' => $size->getKey(),
                'delta' => $after - (int) $size->getOriginal('stock_quantity'),
                'quantity_after' => $after,
                'reason' => StockMovementReason::Manual,
                'user_id' => auth('web')->id(), // staff only; never a customer id
            ]);
        });

        // StockService moves the product total by the same delta itself.
        $sync = function (ProductSize $size): void {
            if (! StockService::isObserverSuppressed()) {
                Product::syncFromSizes((int) $size->product_id);
            }
        };

        static::saved($sync);
        static::deleted($sync);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'price_npr' => 'decimal:2',
            'stock_quantity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function stockStatus(): Attribute
    {
        return Attribute::get(fn (): StockStatus => StockStatus::forQuantity((int) $this->stock_quantity));
    }
}
