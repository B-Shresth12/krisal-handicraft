<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ResetPasswordRequest;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Http\Resources\Api\CustomerResource;
use App\Services\ShippingResolver;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::make(['customer' => CustomerResource::make($request->user('customer'))->resolve()]);
    }

    public function update(UpdateProfileRequest $request, ShippingResolver $shipping): JsonResponse
    {
        $customer = $request->user('customer');
        $data = $request->validated();

        if (array_key_exists('country', $data)) {
            $data['country'] = $shipping->isoCode($data['country']);
        }

        $customer->fill($data)->save();

        return ApiResponse::make(['customer' => CustomerResource::make($customer)->resolve()]);
    }

    public function password(ResetPasswordRequest $request): JsonResponse
    {
        $customer = $request->user('customer');

        if (! Hash::check($request->validated('currentPassword'), (string) $customer->password)) {
            throw ValidationException::withMessages(['currentPassword' => 'The current password is incorrect.']);
        }

        $customer->password = $request->validated('password');
        $customer->save();
        $customer->tokens()->whereKeyNot($customer->currentAccessToken()->getKey())->delete();

        return ApiResponse::make(['message' => 'Password updated.']);
    }
}
