<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Modules\Customer\Application\Actions\DeleteAddress;
use Modules\Customer\Application\Actions\SaveAddress;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Http\Api\V1\AddressRules;
use Modules\Customer\Http\Api\V1\Resources\AddressResource;

/**
 * Addresses nested under a customer. Every lookup goes through the customer's relation, so an
 * address id belonging to another customer is a 404 (no BOLA).
 */
final class CustomerAddressController
{
    public function index(string $customer): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Address::class);
        Gate::authorize('viewAny', Customer::class);

        return AddressResource::collection($this->customer($customer)->addresses()->orderBy('id')->get());
    }

    public function show(string $customer, string $address): AddressResource
    {
        Gate::authorize('viewAny', Customer::class);

        $record = $this->address($this->customer($customer), $address);
        Gate::authorize('view', $record);

        return new AddressResource($record);
    }

    public function store(Request $request, string $customer): JsonResponse
    {
        Gate::authorize('create', Address::class);

        $owner = $this->customer($customer);
        $address = SaveAddress::make()->handle($owner, $request->validate(AddressRules::for()));

        return (new AddressResource($address->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $customer, string $address): AddressResource
    {
        $owner = $this->customer($customer);
        $record = $this->address($owner, $address);
        Gate::authorize('update', $record);

        return new AddressResource(SaveAddress::make()->handle($owner, $request->validate(AddressRules::for(partial: true)), $record)->refresh());
    }

    public function destroy(string $customer, string $address): Response
    {
        $record = $this->address($this->customer($customer), $address);
        Gate::authorize('delete', $record);

        DeleteAddress::make()->handle($record);

        return response()->noContent();
    }

    private function customer(string $publicId): Customer
    {
        return Customer::query()->where('public_id', $publicId)->firstOrFail();
    }

    private function address(Customer $customer, string $publicId): Address
    {
        return $customer->addresses()->where('public_id', $publicId)->firstOrFail();
    }
}
