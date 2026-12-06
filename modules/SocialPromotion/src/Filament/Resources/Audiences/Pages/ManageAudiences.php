<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Audiences\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\SocialPromotion\Application\Actions\UpsertAudienceAction;
use Modules\SocialPromotion\Filament\Resources\Audiences\AudienceResource;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

final class ManageAudiences extends ManageRecords
{
    protected static string $resource = AudienceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('3xl')
                ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                    $action,
                    fn (): Model => app(UpsertAudienceAction::class)->handle(null, $data),
                )),
        ];
    }
}
