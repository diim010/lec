<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Channels\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\SocialPromotion\Application\Actions\UpsertChannelAction;
use Modules\SocialPromotion\Filament\Resources\Channels\ChannelResource;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

final class ManageChannels extends ManageRecords
{
    protected static string $resource = ChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('2xl')
                ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                    $action,
                    fn (): Model => app(UpsertChannelAction::class)->handle(null, $data),
                )),
        ];
    }
}
