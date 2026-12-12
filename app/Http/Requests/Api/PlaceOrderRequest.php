<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentMethod;
use App\Rules\KnownCountry;
use App\Support\ClientCountry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $useShipping = $this->input('useShippingForBilling');

        if (is_string($useShipping) || is_int($useShipping)) {
            $this->merge([
                'useShippingForBilling' => filter_var($useShipping, FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        $this->merge([
            'idempotencyKey' => $this->header('Idempotency-Key'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotencyKey' => ['nullable', 'string', 'max:100'],

            // Empty or absent: the requester's server cart is used instead.
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.productId' => ['required', 'string', 'max:100'],
            'items.*.color' => ['nullable', 'string', 'max:150'],
            'items.*.size' => ['nullable', 'string', 'max:150'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],

            'couponCode' => ['nullable', 'string', 'max:100'],
            'paymentMethod' => [
                'bail',
                'required',
                Rule::enum(PaymentMethod::class)->only(PaymentMethod::enabled()),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $country = $this->input('shippingAddress.country');
                    $iso = is_string($country) ? ClientCountry::isoCode($country) : null;

                    // An unknown country is reported by its own rule.
                    if ($iso !== null && ! PaymentMethod::from($value)->serves($iso)) {
                        $fail('This payment method is not available for the delivery country.');
                    }
                },
            ],
            'useShippingForBilling' => ['required', 'boolean'],

            'shippingAddress' => ['required', 'array'],
            'shippingAddress.fullName' => ['required', 'string', 'min:2', 'max:80'],
            'shippingAddress.email' => ['required', 'string', 'email', 'max:190'],
            'shippingAddress.phone' => ['required', 'string', 'min:7', 'max:18'],
            'shippingAddress.address' => ['required', 'string', 'min:5', 'max:255'],
            'shippingAddress.city' => ['required', 'string', 'min:2', 'max:100'],
            'shippingAddress.province' => ['required', 'string', 'min:2', 'max:100'],
            'shippingAddress.postalCode' => ['required', 'string', 'min:2', 'max:20'],
            'shippingAddress.country' => [
                'required',
                'string',
                'min:2',
                'max:120',
                new KnownCountry,
            ],
            'shippingAddress.orderNotes' => ['nullable', 'string', 'max:400'],

            'billingAddress' => ['nullable', 'array'],
            'billingAddress.fullName' => [
                'required_unless:useShippingForBilling,true',
                'nullable',
                'string',
                'min:2',
                'max:80',
            ],
            'billingAddress.address' => [
                'required_unless:useShippingForBilling,true',
                'nullable',
                'string',
                'min:5',
                'max:255',
            ],
            'billingAddress.city' => [
                'required_unless:useShippingForBilling,true',
                'nullable',
                'string',
                'min:2',
                'max:100',
            ],
            'billingAddress.province' => ['nullable', 'string', 'max:100'],
            'billingAddress.postalCode' => ['nullable', 'string', 'max:20'],
            'billingAddress.country' => ['nullable', 'string', 'max:120', new KnownCountry],
        ];
    }
}
