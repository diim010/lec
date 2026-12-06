<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\SocialPromotion\Application\Actions\EstimateAudienceAction;
use Modules\SocialPromotion\Application\Actions\UpsertAudienceAction;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Http\Api\V1\Resources\AudienceResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Audience> */
final class AudienceController extends CrudController
{
    protected string $model = Audience::class;

    protected string $resource = AudienceResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('code'),
            AllowedFilter::exact('locale'),
            AllowedFilter::exact('consent_required'),
            AllowedFilter::exact('is_active'),
        ];
    }

    protected function sorts(): array
    {
        return ['code', 'estimated_size', 'created_at'];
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
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('social_audiences', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'array'],
            'description.*' => ['nullable', 'string', 'max:2000'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'segment_codes' => ['sometimes', 'array'],
            'segment_codes.*' => ['string', 'max:64'],
            'include_keywords' => ['sometimes', 'array'],
            'include_keywords.*' => ['string', 'max:128'],
            'negative_keywords' => ['sometimes', 'array'],
            'negative_keywords.*' => ['string', 'max:128'],
            'consent_required' => ['sometimes', 'boolean'],
            'estimated_size' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Audience|null $audience */
        $audience = $record->exists ? $record : null;

        return UpsertAudienceAction::make()->handle($audience, $data);
    }

    public function estimate(Request $request, string $id): JsonResponse
    {
        $audience = $this->find($id, $request);
        Gate::authorize('update', $audience);

        $data = $request->validate([
            'candidates' => ['required', 'array'],
            'candidates.*' => ['array'],
            'candidates.*.consent' => ['sometimes', 'boolean'],
            'candidates.*.locale' => ['sometimes', 'string', 'max:16'],
            'candidates.*.segments' => ['sometimes', 'array'],
            'candidates.*.segments.*' => ['string', 'max:64'],
            'candidates.*.keywords' => ['sometimes', 'array'],
            'candidates.*.keywords.*' => ['string', 'max:128'],
        ]);

        /** @var list<array<string, mixed>> $candidates */
        $candidates = array_values((array) $data['candidates']);

        return response()->json(EstimateAudienceAction::make()->handle($audience, $candidates));
    }
}
