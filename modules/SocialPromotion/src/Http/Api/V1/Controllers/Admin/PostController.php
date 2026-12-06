<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\SocialPromotion\Application\Actions\ApprovePostAction;
use Modules\SocialPromotion\Application\Actions\PublishPostAction;
use Modules\SocialPromotion\Application\Actions\SchedulePostAction;
use Modules\SocialPromotion\Application\Actions\SubmitPostAction;
use Modules\SocialPromotion\Application\Actions\UpsertPostAction;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Http\Api\V1\Resources\PostResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Post> */
final class PostController extends CrudController
{
    protected string $model = Post::class;

    protected string $resource = PostResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('slug'),
            AllowedFilter::exact('status'),
            AllowedFilter::exact('campaign_code'),
            AllowedFilter::callback('channel', fn (Builder $query, mixed $value): Builder => $query->whereHas('channel', fn (Builder $inner) => $inner->whereIn('public_id', (array) $value))),
            AllowedFilter::callback('audience', fn (Builder $query, mixed $value): Builder => $query->whereHas('audience', fn (Builder $inner) => $inner->whereIn('public_id', (array) $value))),
        ];
    }

    protected function sorts(): array
    {
        return ['slug', 'created_at', 'updated_at', 'scheduled_at', 'published_at', 'estimated_reach'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function includes(): array
    {
        return ['channel', 'audience', 'keywords'];
    }

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query->with(['channel', 'audience']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'slug' => ['sometimes', 'string', 'max:150', 'alpha_dash', Rule::unique('social_posts', 'slug')->ignore($record)],
            'channel_id' => [$required, 'string', Rule::exists('social_channels', 'public_id')],
            'campaign_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'audience_id' => ['sometimes', 'nullable', 'string', Rule::exists('social_audiences', 'public_id')],
            'title' => ['sometimes', 'array'],
            'title.*' => ['nullable', 'string', 'max:255'],
            'caption' => ['sometimes', 'array'],
            'caption.*' => ['nullable', 'string', 'max:5000'],
            'media' => ['sometimes', 'array'],
            'media.*' => ['array'],
            'link_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url'],
            'utm_source' => ['sometimes', 'nullable', 'string', 'max:64'],
            'utm_medium' => ['sometimes', 'nullable', 'string', 'max:64'],
            'utm_campaign' => ['sometimes', 'nullable', 'string', 'max:64'],
            'utm_term' => ['sometimes', 'nullable', 'string', 'max:150'],
            'utm_content' => ['sometimes', 'nullable', 'string', 'max:64'],
            'keyword_ids' => ['sometimes', 'array'],
            'keyword_ids.*' => ['string', Rule::exists('social_keywords', 'public_id')],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Post|null $post */
        $post = $record->exists ? $record : null;
        $data = $this->mapPublicIds($data);

        return UpsertPostAction::make()->handle($post, $data, $request->user()?->getAuthIdentifier());
    }

    public function submit(Request $request, string $id): JsonResource
    {
        $post = $this->find($id, $request);
        Gate::authorize('update', $post);

        return new $this->resource(SubmitPostAction::make()->handle($post));
    }

    public function approve(Request $request, string $id): JsonResource
    {
        $post = $this->find($id, $request);
        Gate::authorize('approve', $post);

        $data = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $post = ApprovePostAction::make()->handle(
            $post,
            (int) $request->user()->getAuthIdentifier(),
            isset($data['note']) ? (string) $data['note'] : null,
        );

        return new $this->resource($post);
    }

    public function schedule(Request $request, string $id): JsonResource
    {
        $post = $this->find($id, $request);
        Gate::authorize('schedule', $post);

        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
        ]);

        $post = SchedulePostAction::make()->handle($post, Carbon::parse((string) $data['scheduled_at']));

        return new $this->resource($post);
    }

    public function publish(Request $request, string $id): JsonResource
    {
        $post = $this->find($id, $request);
        Gate::authorize('publish', $post);

        $post = PublishPostAction::make()->handle($post, $request->user()?->getAuthIdentifier());

        return new $this->resource($post);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapPublicIds(array $data): array
    {
        if (isset($data['channel_id']) && is_string($data['channel_id'])) {
            $data['channel_id'] = Channel::query()->where('public_id', $data['channel_id'])->value('id');
        }

        if (array_key_exists('audience_id', $data)) {
            $data['audience_id'] = is_string($data['audience_id']) && $data['audience_id'] !== ''
                ? Audience::query()->where('public_id', $data['audience_id'])->value('id')
                : null;
        }

        if (isset($data['keyword_ids']) && is_array($data['keyword_ids'])) {
            $data['keyword_ids'] = Keyword::query()
                ->whereIn('public_id', array_values(array_filter($data['keyword_ids'], 'is_string')))
                ->pluck('id')
                ->all();
        }

        return $data;
    }
}
