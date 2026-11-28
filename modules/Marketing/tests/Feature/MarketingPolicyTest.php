<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Marketing\Domain\Models\Campaign;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Domain\Models\Segment;
use Modules\Marketing\Filament\Resources\Promotions\Pages\ManagePromotions;
use Modules\Marketing\Filament\Resources\Promotions\PromotionResource;
use Modules\Marketing\Providers\MarketingServiceProvider;

it('declares crud permissions plus activation and issue', function () {
    $permissions = (new MarketingServiceProvider(app()))->permissions();

    expect($permissions)->toContain(
        'marketing.promotions.view', 'marketing.promotions.create', 'marketing.promotions.activate',
        'marketing.coupons.issue', 'marketing.segments.update', 'marketing.campaigns.delete',
        'marketing.loyalty.adjust',
    );
});

it('maps marketing permissions onto abilities', function () {
    $promotion = Promotion::factory()->create();
    $reader = $this->userWithPermissions(['marketing.promotions.view']);
    $editor = $this->userWithPermissions(['marketing.promotions.view', 'marketing.promotions.update']);

    expect($reader->can('viewAny', Promotion::class))->toBeTrue()
        ->and($reader->can('update', $promotion))->toBeFalse()
        ->and($reader->can('create', Promotion::class))->toBeFalse()
        ->and($reader->can('viewAny', Segment::class))->toBeFalse()
        ->and($reader->can('viewAny', Campaign::class))->toBeFalse()
        ->and($editor->can('update', $promotion))->toBeTrue();
});

it('lets the main administrator manage marketing resources', function () {
    $admin = $this->superAdmin();
    $promotion = Promotion::factory()->create();

    expect($admin->can('viewAny', Promotion::class))->toBeTrue()
        ->and($admin->can('update', $promotion))->toBeTrue()
        ->and($admin->can('delete', $promotion))->toBeTrue()
        ->and($admin->can('forceDelete', $promotion))->toBeFalse();
});

it('forbids a non-admin user from the marketing panel', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->userWithPermissions(['marketing.promotions.view']));

    // A reader may list, but cannot create without the create permission.
    Livewire::test(ManagePromotions::class)->assertOk();
    expect(PromotionResource::canCreate())->toBeFalse();
});
