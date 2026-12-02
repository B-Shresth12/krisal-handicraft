<?php

namespace App\Http\Requests\Api;

use App\Rules\KnownCountry;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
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
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'phone' => ['sometimes', 'nullable', 'string', 'min:7', 'max:18'],
            'country' => ['sometimes', 'nullable', 'string', 'max:120', new KnownCountry],
        ];
    }
}
