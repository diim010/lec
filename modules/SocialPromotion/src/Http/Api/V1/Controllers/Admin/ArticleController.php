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
use Modules\SocialPromotion\Application\Actions\ApproveArticleAction;
use Modules\SocialPromotion\Application\Actions\PublishArticleAction;
use Modules\SocialPromotion\Application\Actions\ScheduleArticleAction;
use Modules\SocialPromotion\Application\Actions\SubmitArticleAction;
use Modules\SocialPromotion\Application\Actions\UpsertArticleAction;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Http\Api\V1\Resources\ArticleResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Article> */
final class ArticleController extends CrudController
{
    protected string $model = Article::class;

    protected string $resource = ArticleResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('locale'),
            AllowedFilter::exact('slug'),
            AllowedFilter::exact('status'),
            AllowedFilter::exact('is_featured'),
            AllowedFilter::exact('allow_comments'),
            AllowedFilter::callback('search', fn (Builder $query, mixed $value): Builder => $query->where(function (Builder $inner) use ($value): void {
                $term = is_string($value) ? trim($value) : '';
                if ($term === '') {
                    return;
                }

                $like = '%'.addcslashes($term, '\\%_').'%';
                $inner->where('slug', 'ilike', $like)
                    ->orWhereRaw('title::text ILIKE ?', [$like])
                    ->orWhereRaw('excerpt::text ILIKE ?', [$like]);
            })),
        ];
    }

    protected function sorts(): array
    {
        return ['slug', 'created_at', 'updated_at', 'published_at', 'scheduled_at', 'reading_minutes', 'views_count'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';
        $article = $record instanceof Article ? $record : null;
        $locale = request()->string(
            'locale',
            $article instanceof Article ? (string) $article->locale : (string) config('social.default_locale', 'en'),
        )->value();

        return [
            'locale' => ['sometimes', 'string', 'max:16'],
            'slug' => [$required, 'string', 'max:150', 'alpha_dash', Rule::unique('social_articles', 'slug')->where(fn ($query) => $query->where('locale', $locale))->ignore($record)],
            'title' => [$required, 'array'],
            'title.*' => ['nullable', 'string', 'max:255'],
            'excerpt' => ['sometimes', 'array'],
            'excerpt.*' => ['nullable', 'string', 'max:2000'],
            'body' => ['sometimes', 'array'],
            'body.*' => ['nullable', 'string'],
            'content_format' => ['sometimes', 'string', Rule::in(['markdown', 'html'])],
            'seo_title' => ['sometimes', 'array'],
            'seo_title.*' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'array'],
            'seo_description.*' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url'],
            'cover_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url'],
            'related_product_ids' => ['sometimes', 'array'],
            'related_product_ids.*' => ['integer', 'min:1'],
            'is_featured' => ['sometimes', 'boolean'],
            'allow_comments' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Article|null $article */
        $article = $record->exists ? $record : null;

        return UpsertArticleAction::make()->handle($article, $data, $request->user()?->getAuthIdentifier());
    }

    public function submit(Request $request, string $id): JsonResource
    {
        $article = $this->find($id, $request);
        Gate::authorize('update', $article);

        return new $this->resource(SubmitArticleAction::make()->handle($article));
    }

    public function approve(Request $request, string $id): JsonResource
    {
        $article = $this->find($id, $request);
        Gate::authorize('approve', $article);

        $data = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $article = ApproveArticleAction::make()->handle(
            $article,
            (int) $request->user()->getAuthIdentifier(),
            isset($data['note']) ? (string) $data['note'] : null,
        );

        return new $this->resource($article);
    }

    public function schedule(Request $request, string $id): JsonResource
    {
        $article = $this->find($id, $request);
        Gate::authorize('publish', $article);

        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
        ]);

        $article = ScheduleArticleAction::make()->handle($article, Carbon::parse((string) $data['scheduled_at']));

        return new $this->resource($article);
    }

    public function publish(Request $request, string $id): JsonResource
    {
        $article = $this->find($id, $request);
        Gate::authorize('publish', $article);

        $data = $request->validate([
            'force' => ['sometimes', 'boolean'],
        ]);

        $article = PublishArticleAction::make()->handle($article, (bool) ($data['force'] ?? false));

        return new $this->resource($article);
    }
}
