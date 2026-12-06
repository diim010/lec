<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\SocialPromotion\Application\Actions\UpsertCampaignAction;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Http\Api\V1\Resources\CampaignResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Campaign> */
final class CampaignController extends CrudController
{
    protected string $model = Campaign::class;

    protected string $resource = CampaignResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('code'),
            AllowedFilter::exact('goal'),
            AllowedFilter::exact('is_active'),
        ];
    }

    protected function sorts(): array
    {
        return ['code', 'starts_at', 'ends_at', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('social_campaigns', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:255'],
            'goal' => ['sometimes', 'string', Rule::in(['awareness', 'engagement', 'traffic', 'sales'])],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Campaign|null $campaign */
        $campaign = $record->exists ? $record : null;

        return UpsertCampaignAction::make()->handle($campaign, $data);
    }
}
