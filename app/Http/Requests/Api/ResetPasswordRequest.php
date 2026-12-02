<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Used for both the forgot-password reset and the signed-in password change;
 * `passwordConfirmation` maps to Laravel's `password_confirmation`.
 */
class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['password_confirmation' => $this->input('passwordConfirmation')]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $password = ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()];

        if ($this->is('api/v1/me/password')) {
            return ['currentPassword' => ['required', 'string'], 'password' => $password];
        }

        return [
            'email' => ['required', 'string', 'email', 'max:190'],
            'token' => ['required', 'string'],
            'password' => $password,
        ];
    }
}
