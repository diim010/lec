<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Modules\Core\Application\Action;
use Modules\SocialPromotion\Domain\Models\Campaign;

final class UpsertCampaignAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?Campaign $campaign, array $data): Campaign
    {
        $campaign ??= new Campaign;
        $campaign->fill(Arr::only($data, [
            'code', 'name', 'goal', 'starts_at', 'ends_at', 'is_active',
        ]));
        $campaign->save();

        return $campaign;
    }
}
