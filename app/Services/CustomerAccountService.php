<?php

namespace App\Services;

use App\Http\Resources\Api\CustomerResource;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Registration, login and token issuing for storefront customers.
 */
class CustomerAccountService
{
    public const TOKEN_NAME = 'storefront';

    public const TOKEN_ABILITY = 'customer';

    public function __construct(
        private readonly ShippingResolver $shipping,
        private readonly EmailVerificationService $verification,
    ) {}

    /**
     * Create an account, or claim the guest row created by guest checkout.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data): Customer
    {
        $customer = DB::transaction(function () use ($data): Customer {
            $email = mb_strtolower(trim((string) $data['email']));

            $customer = Customer::query()->where('email', $email)->lockForUpdate()->first()
                ?? new Customer(['email' => $email]);

            if ($customer->exists && ! $customer->isGuest()) {
                throw ValidationException::withMessages(['email' => 'This email is already registered.']);
            }

            $customer->name = $data['name'];
            $customer->password = $data['password'];

            if (filled($data['phone'] ?? null)) {
                $customer->phone = $data['phone'];
            }

            if (filled($data['country'] ?? null)) {
                $customer->country = $this->shipping->isoCode($data['country']);
            }

            // Claiming a guest row does not prove ownership of the inbox.
            $customer->email_verified_at = null;
            $customer->save();

            return $customer;
        });

        $this->verification->send($customer);

        return $customer;
    }

    /**
     * The customer for valid credentials, or null. Guest rows cannot log in.
     */
    public function attempt(string $email, string $password): ?Customer
    {
        $customer = Customer::query()->where('email', mb_strtolower(trim($email)))->first();

        if ($customer === null || $customer->isGuest()) {
            // Spend comparable time so unknown emails are not distinguishable.
            Hash::make($password);

            return null;
        }

        return Hash::check($password, $customer->password) ? $customer : null;
    }

    /**
     * The shared auth response body (without the envelope).
     *
     * @return array<string, mixed>
     */
    public function tokenResponse(Customer $customer): array
    {
        $minutes = config('sanctum.expiration');
        $expiresAt = filled($minutes) ? now()->addMinutes((int) $minutes) : null;

        $token = $customer->createToken(self::TOKEN_NAME, [self::TOKEN_ABILITY], $expiresAt);

        return [
            'customer' => CustomerResource::make($customer)->resolve(),
            'token' => $token->plainTextToken,
            'tokenType' => 'Bearer',
            'expiresAt' => $expiresAt?->toIso8601String(),
            'emailVerificationRequired' => $customer->email_verified_at === null,
        ];
    }
}
