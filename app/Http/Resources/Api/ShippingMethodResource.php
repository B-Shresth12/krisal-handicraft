<?php

namespace App\Http\Resources\Api;

use App\Models\ShippingMethod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ShippingMethod
 */
class ShippingMethodResource extends JsonResource
{
    /**
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->resource->code,
            'name' => $this->resource->name,
            'deliveryTime' => (string) $this->resource->delivery_time,
            'price' => (float) $this->resource->price,
        ];

        if ($this->resource->free_threshold !== null) {
            $payload['freeThreshold'] = (float) $this->resource->free_threshold;
        }

        $payload['priceNpr'] = (int) $this->resource->effective_price_npr;

        if ($this->resource->effective_free_threshold_npr !== null) {
            $payload['freeThresholdNpr'] = (int) $this->resource->effective_free_threshold_npr;
        }

        return $payload;
    }
}
