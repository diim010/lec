<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Http\Api\V1\Resources\RuleResource;

/**
 * /admin/products/{product}/rules — option rules (requires / excludes / shows_if).
 */
final class OptionRuleController
{
    public function index(string $product): AnonymousResourceCollection
    {
        $model = $this->product($product);
        Gate::authorize('view', $model);

        return RuleResource::collection($model->optionRules()->get());
    }

    public function store(Request $request, string $product): JsonResponse
    {
        $model = $this->product($product);
        Gate::authorize('update', $model);

        $rule = SaveOptionRule::make()->handle($model, $this->validated($request, false));

        return (new RuleResource($rule->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $product, string $rule): RuleResource
    {
        $model = $this->product($product);
        Gate::authorize('update', $model);

        $existing = $model->optionRules()->where('public_id', $rule)->firstOrFail();
        $saved = SaveOptionRule::make()->handle($model, [...$existing->only(['type', 'condition', 'target', 'priority', 'is_active']), 'message' => $existing->getTranslations('message'), ...$this->validated($request, true)], $existing);

        return new RuleResource($saved->refresh());
    }

    public function destroy(string $product, string $rule): Response
    {
        $model = $this->product($product);
        Gate::authorize('update', $model);

        $model->optionRules()->where('public_id', $rule)->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial): array
    {
        $sometimes = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'type' => [$sometimes, Rule::enum(OptionRuleType::class)],
            'condition' => [$sometimes, 'array'],
            'target' => [$sometimes, 'array'],
            'target.option' => ['required_with:target', 'string'],
            'target.values' => ['nullable', 'array'],
            'target.values.*' => ['string'],
            'message' => ['sometimes', 'array'],
            'message.*' => ['nullable', 'string', 'max:255'],
            'priority' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function product(string $publicId): Product
    {
        return Product::query()->where('public_id', $publicId)->firstOrFail();
    }
}
