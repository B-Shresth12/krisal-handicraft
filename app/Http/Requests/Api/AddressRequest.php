<?php

namespace App\Http\Requests\Api;

use App\Rules\KnownCountry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saved-address rules, identical to the checkout shipping address. PATCH
 * validates only the keys that are sent.
 */
class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'label' => ['sometimes', 'nullable', 'string', 'max:50'],
            'fullName' => [...$required, 'string', 'min:2', 'max:80'],
            'phone' => [...$required, 'string', 'min:7', 'max:18'],
            'address' => [...$required, 'string', 'min:5', 'max:255'],
            'city' => [...$required, 'string', 'min:2', 'max:100'],
            'province' => [...$required, 'string', 'min:2', 'max:100'],
            'postalCode' => [...$required, 'string', 'min:2', 'max:20'],
            'country' => [...$required, 'string', 'min:2', 'max:120', new KnownCountry],
            'isDefault' => ['sometimes', 'boolean'],
        ];
    }
}
