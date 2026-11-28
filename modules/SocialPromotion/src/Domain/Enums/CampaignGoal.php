<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum CampaignGoal: string implements HasLabel
{
    case Awareness = 'awareness';
    case Engagement = 'engagement';
    case Traffic = 'traffic';
    case Conversion = 'conversion';

    public function getLabel(): string
    {
        return __('social::enums.campaign_goal.'.$this->value);
    }
}
