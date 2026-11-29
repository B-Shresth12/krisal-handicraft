<?php

namespace App\Http\Requests\Api;

use App\Services\ShippingResolver;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ShippingMethodsRequest extends FormRequest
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
            'country' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $country = $this->query('country');

                if (! is_string($country) || trim($country) === '') {
                    return;
                }

                if (app(ShippingResolver::class)->isoCode($country) === null) {
                    $validator->errors()->add('country', 'The selected country is not recognised.');
                }
            },
        ];
    }
}
