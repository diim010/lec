<?php

use Modules\Customer\Application\Data\CustomerData;
use Modules\Customer\Domain\Contracts\CustomerDirectory;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Marketing\Domain\Contracts\SegmentMembership;
use Modules\Marketing\Domain\Models\Segment;

function customerFixture(int $id, CustomerType $type, bool $acceptsMarketing, int $groupId): CustomerData
{
    return new CustomerData(
        id: $id,
        publicId: '01J9TEST00000000000000000',
        userId: null,
        groupId: $groupId,
        type: $type,
        email: 'customer@example.test',
        firstName: 'Test',
        lastName: 'Customer',
        phone: null,
        locale: 'ru',
        currency: 'RUB',
        taxId: null,
        acceptsMarketing: $acceptsMarketing,
        isActive: true,
        isAnonymized: false,
        defaultBillingAddress: null,
        defaultShippingAddress: null,
    );
}

it('returns no segments for an unknown customer', function () {
    $directory = Mockery::mock(CustomerDirectory::class);
    $directory->shouldReceive('find')->once()->with(404)->andReturnNull();
    app()->instance(CustomerDirectory::class, $directory);

    expect(app(SegmentMembership::class)->segmentsOf(404))->toBe([]);
});

it('returns only matching active segments', function () {
    $business = Segment::factory()->withConditions([['type' => 'customer_type_in', 'value' => ['business']]])->create();
    $consented = Segment::factory()->withConditions([['type' => 'accepts_marketing', 'value' => true]])->create();
    Segment::factory()->withConditions([['type' => 'accepts_marketing', 'value' => false]])->create();
    $inactive = Segment::factory()->withConditions([['type' => 'customer_group_in', 'value' => [2]]])->create(['is_active' => false]);

    $directory = Mockery::mock(CustomerDirectory::class);
    $directory->shouldReceive('find')->once()->with(5)->andReturn(customerFixture(5, CustomerType::Business, true, 2));
    app()->instance(CustomerDirectory::class, $directory);

    $ids = app(SegmentMembership::class)->segmentsOf(5);

    expect($ids)->toContain($business->id, $consented->id)
        ->and($ids)->not->toContain($inactive->id)
        ->and(count($ids))->toBe(2);
});

it('does not include a customer without consent in consent-only segments', function () {
    $consented = Segment::factory()->withConditions([['type' => 'accepts_marketing', 'value' => true]])->create();

    $directory = Mockery::mock(CustomerDirectory::class);
    $directory->shouldReceive('find')->once()->with(6)->andReturn(customerFixture(6, CustomerType::Person, false, 2));
    app()->instance(CustomerDirectory::class, $directory);

    expect(app(SegmentMembership::class)->segmentsOf(6))->not->toContain($consented->id);
});
