<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AddressRequest;
use App\Http\Resources\Api\CustomerAddressResource;
use App\Models\CustomerAddress;
use App\Services\CustomerAddressService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function __construct(private readonly CustomerAddressService $addresses) {}

    public function index(Request $request): JsonResponse
    {
        $addresses = $request->user('customer')->addresses()->orderByDesc('is_default')->orderBy('id')->get();

        return ApiResponse::make(['addresses' => CustomerAddressResource::collection($addresses)->resolve()]);
    }

    public function store(AddressRequest $request): JsonResponse
    {
        $address = $this->addresses->create($request->user('customer'), $request->validated());

        return ApiResponse::make(['address' => CustomerAddressResource::make($address)->resolve()], 201);
    }

    public function update(AddressRequest $request, string $id): JsonResponse
    {
        $customer = $request->user('customer');
        $address = $this->addresses->update($customer, $this->find($request, $id), $request->validated());

        return ApiResponse::make(['address' => CustomerAddressResource::make($address)->resolve()]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->addresses->delete($request->user('customer'), $this->find($request, $id));

        return ApiResponse::make(['message' => 'Address deleted.']);
    }

    public function makeDefault(Request $request, string $id): JsonResponse
    {
        $address = $this->addresses->makeDefault($request->user('customer'), $this->find($request, $id));

        return ApiResponse::make(['address' => CustomerAddressResource::make($address)->resolve()]);
    }

    /**
     * Another customer's address is indistinguishable from a missing one.
     */
    private function find(Request $request, string $id): CustomerAddress
    {
        return $request->user('customer')->addresses()->findOrFail($id);
    }
}
