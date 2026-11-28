<?php

declare(strict_types=1);

namespace Modules\Marketing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Marketing\Domain\Enums\PromotionStatus;
use Modules\Marketing\Domain\Models\Campaign;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Domain\Models\Segment;

final class MarketingSeeder extends Seeder
{
    public function run(): void
    {
        $promotion = Promotion::query()->firstOrCreate(
            ['code' => 'welcome10'],
            [
                'name' => ['en' => 'Welcome −10%', 'ru' => 'Приветствие −10%'],
                'status' => PromotionStatus::Active,
                'priority' => 10,
                'match_mode' => 'all',
                'conditions' => [['type' => 'first_order', 'value' => true]],
                'actions' => [['type' => 'percent_off', 'value' => '10']],
                'is_stackable' => false,
                'stop_further_rules' => false,
            ],
        );

        $segment = Segment::query()->firstOrCreate(
            ['code' => 'business'],
            [
                'name' => ['en' => 'Business customers', 'ru' => 'Юридические лица'],
                'conditions' => [['type' => 'customer_type_in', 'value' => ['business']]],
                'is_active' => true,
            ],
        );

        $campaign = Campaign::query()->firstOrCreate(
            ['code' => 'welcome'],
            [
                'name' => ['en' => 'Welcome campaign', 'ru' => 'Приветственная кампания'],
                'channel' => 'onsite',
                'is_active' => true,
            ],
        );

        $campaign->promotions()->syncWithoutDetaching([$promotion->id]);
    }
}
