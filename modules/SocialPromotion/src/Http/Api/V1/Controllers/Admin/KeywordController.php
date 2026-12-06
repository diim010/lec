<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\SocialPromotion\Application\Actions\UpsertKeywordAction;
use Modules\SocialPromotion\Domain\Enums\KeywordIntent;
use Modules\SocialPromotion\Domain\Enums\KeywordMatchType;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Http\Api\V1\Resources\KeywordResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Keyword> */
final class KeywordController extends CrudController
{
    protected string $model = Keyword::class;

    protected string $resource = KeywordResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('locale'),
            AllowedFilter::exact('match_type'),
            AllowedFilter::exact('intent'),
            AllowedFilter::exact('topic'),
            AllowedFilter::exact('is_active'),
            AllowedFilter::partial('phrase'),
        ];
    }

    protected function sorts(): array
    {
        return ['phrase', 'weight', 'usage_count', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'phrase';
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'phrase' => [$required, 'string', 'max:255'],
            'normalized' => ['sometimes', 'nullable', 'string', 'max:255'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'match_type' => ['sometimes', Rule::enum(KeywordMatchType::class)],
            'intent' => ['sometimes', Rule::enum(KeywordIntent::class)],
            'topic' => ['sometimes', 'nullable', 'string', 'max:128'],
            'weight' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Keyword|null $keyword */
        $keyword = $record->exists ? $record : null;

        return UpsertKeywordAction::make()->handle($keyword, $data);
    }
}
