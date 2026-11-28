<?php

use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Marketing\Domain\Models\Campaign;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Domain\Models\Segment;
use Modules\Marketing\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use Modules\Marketing\Filament\Resources\Promotions\Pages\ManagePromotions;
use Modules\Marketing\Filament\Resources\Promotions\PromotionResource;
use Modules\Marketing\Filament\Resources\Segments\Pages\ManageSegments;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->superAdmin());
});

it('renders the marketing screens', function () {
    Livewire::test(ManagePromotions::class)->assertOk();
    Livewire::test(ManageSegments::class)->assertOk();
    Livewire::test(ManageCampaigns::class)->assertOk();

    $this->get(PromotionResource::getUrl('index'))->assertOk();
});

it('creates a promotion from the panel', function () {
    Livewire::test(ManagePromotions::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'code' => 'panel-promo',
            'name.en' => 'Panel promo',
            'name.ru' => 'Промо из панели',
            'status' => 'active',
            'priority' => 5,
            'match_mode' => 'all',
            'conditions' => [['type' => 'cart_subtotal_min', 'value' => '1000']],
            'actions' => [['type' => 'percent_off', 'value' => '10']],
            'is_stackable' => true,
            'stop_further_rules' => false,
        ])
        ->assertHasNoFormErrors();

    $promotion = Promotion::query()->where('code', 'panel-promo')->firstOrFail();

    expect($promotion->status->value)->toBe('active')
        ->and($promotion->priority)->toBe(5)
        ->and($promotion->conditions)->toBe([['type' => 'cart_subtotal_min', 'value' => '1000']])
        ->and($promotion->actions)->toBe([['type' => 'percent_off', 'value' => '10']]);
});

it('requires a code and a default translation when creating a promotion', function () {
    Livewire::test(ManagePromotions::class)
        ->callAction(TestAction::make(CreateAction::class), ['code' => '', 'name.en' => ''])
        ->assertHasFormErrors(['code' => 'required']);

    expect(Promotion::query()->count())->toBe(0);
});

it('rejects a duplicate promotion code', function () {
    Promotion::factory()->create(['code' => 'taken']);

    Livewire::test(ManagePromotions::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'code' => 'taken',
            'name.en' => 'Other',
            'name.ru' => 'Другая',
        ])
        ->assertHasFormErrors(['code']);
});

it('creates a segment and a campaign from the panel', function () {
    Livewire::test(ManageSegments::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'code' => 'vip',
            'name.en' => 'VIP',
            'name.ru' => 'VIP',
            'conditions' => [['type' => 'accepts_marketing', 'value' => true]],
            'is_active' => true,
        ])
        ->assertHasNoFormErrors();

    Livewire::test(ManageCampaigns::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'code' => 'summer',
            'name.en' => 'Summer',
            'name.ru' => 'Лето',
            'channel' => 'onsite',
            'is_active' => true,
        ])
        ->assertHasNoFormErrors();

    expect(Segment::query()->where('code', 'vip')->exists())->toBeTrue()
        ->and(Campaign::query()->where('code', 'summer')->exists())->toBeTrue();
});

it('shows seeded records in the tables', function () {
    $promotion = Promotion::factory()->create(['code' => 'listed']);
    $segment = Segment::factory()->create(['code' => 'listed-seg']);
    $campaign = Campaign::factory()->create(['code' => 'listed-camp']);

    Livewire::test(ManagePromotions::class)->assertCanSeeTableRecords([$promotion]);
    Livewire::test(ManageSegments::class)->assertCanSeeTableRecords([$segment]);
    Livewire::test(ManageCampaigns::class)->assertCanSeeTableRecords([$campaign]);
});
