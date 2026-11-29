<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.lineId' => ['required', 'string', 'max:255'],
            'items.*.productId' => ['required', 'string', 'max:100'],
            'items.*.color' => ['nullable', 'string', 'max:150'],
            'items.*.size' => ['nullable', 'string', 'max:150'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.addedAt' => ['nullable', 'numeric'],
            'couponCode' => ['nullable', 'string', 'max:100'],
            'deliveryMethod' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:120'],
        ];
    }
}
