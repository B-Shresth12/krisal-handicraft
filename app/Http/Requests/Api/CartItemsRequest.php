<?php

namespace App\Http\Requests\Api;

use App\Models\Cart;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /cart/items (one line) and POST /cart/import (many lines).
 */
class CartItemsRequest extends FormRequest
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
        $max = 'max:'.Cart::MAX_LINE_QUANTITY;

        if ($this->is('api/v1/cart/import')) {
            return [
                'items' => ['present', 'array', 'max:50'],
                'items.*.productId' => ['required', 'string', 'max:100'],
                'items.*.color' => ['nullable', 'string', 'max:150'],
                'items.*.size' => ['nullable', 'string', 'max:150'],
                'items.*.quantity' => ['required', 'integer', 'min:1', $max],
            ];
        }

        return [
            'productId' => ['required', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:150'],
            'size' => ['nullable', 'string', 'max:150'],
            'quantity' => ['nullable', 'integer', 'min:1', $max],
        ];
    }
}
