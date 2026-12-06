<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Posts\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\SocialPromotion\Application\Actions\UpsertPostAction;
use Modules\SocialPromotion\Filament\Resources\Posts\PostResource;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

final class ManagePosts extends ManageRecords
{
    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('4xl')
                ->mutateDataUsing(fn (array $data): array => PostResource::normalizeData($data))
                ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                    $action,
                    fn (): Model => app(UpsertPostAction::class)->handle(null, $data, (int) auth()->id()),
                )),
        ];
    }
}
