<?php

namespace App\Http\Resources\Api;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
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
        return [
            'id' => (string) $this->id,
            'name' => (string) $this->name,
            'email' => (string) $this->email,
            'phone' => (string) ($this->phone ?? ''),
            'country' => (string) ($this->country ?? ''),
            'emailVerified' => $this->email_verified_at !== null,
            'createdAt' => $this->created_at?->toIso8601String() ?? '',
        ];
    }
}
