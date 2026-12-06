<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\SocialPromotion\Application\Actions\KillSwitchAction;
use Modules\SocialPromotion\Application\Actions\UpsertChannelAction;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Http\Api\V1\Resources\ChannelResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Channel> */
final class ChannelController extends CrudController
{
    protected string $model = Channel::class;

    protected string $resource = ChannelResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('code'),
            AllowedFilter::exact('platform'),
            AllowedFilter::exact('status'),
            AllowedFilter::exact('locale'),
            AllowedFilter::exact('is_active'),
        ];
    }

    protected function sorts(): array
    {
        return ['code', 'created_at', 'updated_at', 'reach_factor'];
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
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('social_channels', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:255'],
            'platform' => [$required, 'string', Rule::in(['website', 'telegram', 'vk', 'linkedin', 'x'])],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'active', 'paused', 'disabled'])],
            'timezone' => ['sometimes', 'string', 'timezone', 'max:64'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'reach_factor' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'base_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Channel|null $channel */
        $channel = $record->exists ? $record : null;

        return UpsertChannelAction::make()->handle($channel, $data);
    }

    public function killSwitch(): JsonResource
    {
        // The switch is global. Authorize it once against the channel policy,
        // but never pretend an arbitrary channel id scopes the effect.
        Gate::authorize('killSwitch', new Channel);

        $result = KillSwitchAction::make()->handle();

        return new JsonResource($result);
    }
}
