<?php

namespace App\Http\Resources\Api;

use App\Models\CustomerAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerAddress
 */
class CustomerAddressResource extends JsonResource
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
        $address = ['id' => (string) $this->id];

        if (filled($this->label)) {
            $address['label'] = $this->label;
        }

        return $address + [
            'fullName' => $this->full_name,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'province' => $this->province,
            'postalCode' => $this->postal_code,
            'country' => $this->country,
            'isDefault' => (bool) $this->is_default,
        ];
    }
}
