<?php

declare(strict_types=1);

namespace Modules\Marketing\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Marketing\Domain\Contracts\SegmentMembership;
use Modules\Marketing\Domain\Models\Campaign;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Domain\Models\Segment;
use Modules\Marketing\Domain\Policies\CampaignPolicy;
use Modules\Marketing\Domain\Policies\PromotionPolicy;
use Modules\Marketing\Domain\Policies\SegmentPolicy;
use Modules\Marketing\Infrastructure\EloquentSegmentMembership;

final class MarketingServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Marketing';
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return [
            ...Permissions::crud('marketing.promotions', ['activate']),
            ...Permissions::crud('marketing.coupons', ['issue']),
            ...Permissions::crud('marketing.segments'),
            ...Permissions::crud('marketing.campaigns'),
            ...Permissions::crud('marketing.loyalty', ['adjust']),
        ];
    }

    public function register(): void
    {
        $this->app->singleton(SegmentMembership::class, EloquentSegmentMembership::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(Segment::class, SegmentPolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
    }
}
