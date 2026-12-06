<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Keywords\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\SocialPromotion\Application\Actions\UpsertKeywordAction;
use Modules\SocialPromotion\Filament\Resources\Keywords\KeywordResource;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

final class ManageKeywords extends ManageRecords
{
    protected static string $resource = KeywordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('2xl')
                ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                    $action,
                    fn (): Model => app(UpsertKeywordAction::class)->handle(null, $data),
                )),
        ];
    }
}
