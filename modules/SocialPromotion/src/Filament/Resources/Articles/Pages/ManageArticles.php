<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Articles\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\SocialPromotion\Application\Actions\UpsertArticleAction;
use Modules\SocialPromotion\Filament\Resources\Articles\ArticleResource;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

final class ManageArticles extends ManageRecords
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('5xl')
                ->mutateDataUsing(fn (array $data): array => ArticleResource::normalizeData($data))
                ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                    $action,
                    fn (): Model => app(UpsertArticleAction::class)->handle(null, $data, (int) auth()->id()),
                )),
        ];
    }
}
