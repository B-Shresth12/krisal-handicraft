<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saved addresses. Exactly one default per customer whenever any exist; the
 * customer row is locked so concurrent writes cannot break that invariant.
 */
class CustomerAddressService
{
    private const COLUMNS = [
        'label' => 'label',
        'fullName' => 'full_name',
        'phone' => 'phone',
        'address' => 'address',
        'city' => 'city',
        'province' => 'province',
        'postalCode' => 'postal_code',
        'country' => 'country',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Customer $customer, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $data): CustomerAddress {
            $this->lock($customer);
            $count = $customer->addresses()->count();

            if ($count >= CustomerAddress::MAX_PER_CUSTOMER) {
                throw ValidationException::withMessages([
                    'address' => sprintf('You can save up to %d addresses.', CustomerAddress::MAX_PER_CUSTOMER),
                ]);
            }

            $address = $customer->addresses()->create($this->attributes($data) + ['is_default' => false]);

            return $count === 0 || ($data['isDefault'] ?? false) === true
                ? $this->setDefault($customer, $address)
                : $address;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, CustomerAddress $address, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address, $data): CustomerAddress {
            $this->lock($customer);
            $address->update($this->attributes($data));

            return ($data['isDefault'] ?? false) === true ? $this->setDefault($customer, $address) : $address;
        });
    }

    public function delete(Customer $customer, CustomerAddress $address): void
    {
        DB::transaction(function () use ($customer, $address): void {
            $this->lock($customer);
            $address->delete();

            if ($address->is_default) {
                $next = $customer->addresses()->oldest('id')->first();

                if ($next !== null) {
                    $this->setDefault($customer, $next);
                }
            }
        });
    }

    public function makeDefault(Customer $customer, CustomerAddress $address): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address): CustomerAddress {
            $this->lock($customer);

            return $this->setDefault($customer, $address);
        });
    }

    private function setDefault(Customer $customer, CustomerAddress $address): CustomerAddress
    {
        $customer->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
        $address->forceFill(['is_default' => true])->save();

        return $address;
    }

    private function lock(Customer $customer): void
    {
        Customer::query()->whereKey($customer->id)->lockForUpdate()->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = [];

        foreach (self::COLUMNS as $input => $column) {
            if (array_key_exists($input, $data)) {
                $attributes[$column] = $data[$input];
            }
        }

        return $attributes;
    }
}
