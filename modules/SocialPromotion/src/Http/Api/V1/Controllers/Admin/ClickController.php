<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Core\Http\Api\CrudController;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Http\Api\V1\Resources\ClickEventResource;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** @extends CrudController<ClickEvent> */
final class ClickController extends CrudController
{
    protected string $model = ClickEvent::class;

    protected string $resource = ClickEventResource::class;

    protected string $routeKey = 'id';

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('link_id'),
            AllowedFilter::exact('keyword_id'),
        ];
    }

    protected function sorts(): array
    {
        return ['id', 'occurred_at', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-id';
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?Model $record): array
    {
        return [];
    }

    /**
     * @return ClickEvent
     */
    protected function find(string $id, Request $request): Model
    {
        if (! ctype_digit($id)) {
            abort(404);
        }

        return QueryBuilder::for($this->model::query(), $request)
            ->allowedIncludes(...$this->includes())
            ->where($this->routeKey, (int) $id)
            ->firstOrFail();
    }
}
