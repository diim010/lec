<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Campaigns\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\SocialPromotion\Application\Actions\UpsertCampaignAction;
use Modules\SocialPromotion\Filament\Resources\Campaigns\CampaignResource;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

final class ManageCampaigns extends ManageRecords
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('2xl')
                ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                    $action,
                    fn (): Model => app(UpsertCampaignAction::class)->handle(null, $data),
                )),
        ];
    }
}
