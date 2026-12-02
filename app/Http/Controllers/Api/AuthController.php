<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\RegisterRequest;
use App\Http\Requests\Api\ResetPasswordRequest;
use App\Http\Resources\Api\CustomerResource;
use App\Models\Customer;
use App\Services\CustomerAccountService;
use App\Services\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const BAD_CREDENTIALS = 'These credentials do not match our records.';

    public function __construct(
        private readonly CustomerAccountService $accounts,
        private readonly EmailVerificationService $verification,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $customer = $this->accounts->register($request->validated());

        return ApiResponse::make($this->accounts->tokenResponse($customer), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $customer = $this->accounts->attempt($request->validated('email'), $request->validated('password'));

        if ($customer === null) {
            throw ValidationException::withMessages(['email' => self::BAD_CREDENTIALS]);
        }

        return ApiResponse::make($this->accounts->tokenResponse($customer));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user('customer')->currentAccessToken()->delete();

        return ApiResponse::make(['message' => 'Logged out.']);
    }

    public function sendCode(Request $request): JsonResponse
    {
        $this->verification->send($request->user('customer'));

        return ApiResponse::make(['message' => 'A verification code has been sent.']);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $customer = $request->user('customer');

        $this->verification->verify($customer, $data['code']);

        return ApiResponse::make(['customer' => CustomerResource::make($customer->refresh())->resolve()]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);

        // The outcome is never revealed, so emails cannot be enumerated.
        Password::broker('customers')->sendResetLink(['email' => mb_strtolower(trim($data['email']))]);

        return ApiResponse::make(['message' => 'If that email exists, a reset link has been sent.']);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::broker('customers')->reset(
            [
                'email' => mb_strtolower(trim($request->validated('email'))),
                'token' => $request->validated('token'),
                'password' => $request->validated('password'),
            ],
            function (Customer $customer, string $password): void {
                $customer->password = $password;
                $customer->save();
                $customer->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'This password reset link is invalid or has expired.']);
        }

        return ApiResponse::make(['message' => 'Password has been reset.']);
    }
}
