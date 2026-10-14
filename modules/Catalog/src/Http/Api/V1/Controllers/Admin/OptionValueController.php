<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Http\Api\V1\Resources\OptionValueResource;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Values of a library option: /admin/options/{option}/values[/{value}].
 */
final class OptionValueController
{
    public function index(string $option): AnonymousResourceCollection
    {
        $option = $this->option($option);
        Gate::authorize('view', $option);

        return OptionValueResource::collection($option->values()->get());
    }

    public function store(Request $request, string $option): JsonResponse
    {
        $option = $this->option($option);
        Gate::authorize('update', $option);

        $value = $option->values()->create($this->validated($request, $option, null));

        return (new OptionValueResource($value->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $option, string $value): OptionValueResource
    {
        $option = $this->option($option);
        Gate::authorize('update', $option);

        $model = $option->values()->where('public_id', $value)->firstOrFail();
        $model->update($this->validated($request, $option, $model));

        return new OptionValueResource($model->refresh());
    }

    public function destroy(string $option, string $value): Response
    {
        $option = $this->option($option);
        Gate::authorize('update', $option);

        $model = $option->values()->where('public_id', $value)->firstOrFail();

        if (DB::table('catalog_variant_option_values')->where('option_value_id', $model->id)->exists()
            || DB::table('catalog_product_option_values')->where('option_value_id', $model->id)->exists()) {
            throw new DomainRuleViolation(__('catalog::options.errors.value_in_use'), 'option_value_in_use', 409);
        }

        $model->delete();

        return response()->noContent();
    }

    private function option(string $publicId): Option
    {
        return Option::query()->where('public_id', $publicId)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Option $option, ?OptionValue $value): array
    {
        $required = $value ? 'sometimes' : 'required';

        return $request->validate([
            'code' => [$value ? 'prohibited' : 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('catalog_option_values', 'code')->where('option_id', $option->id)],
            'label' => [$required, 'array'],
            'label.*' => ['nullable', 'string', 'max:150'],
            'swatch' => ['nullable', 'string', 'max:64'],
            'price_modifier_type' => ['sometimes', Rule::enum(PriceModifierType::class)],
            'price_modifier_percent' => ['nullable', 'numeric', 'between:-1000,1000'],
            'price_modifier_amounts' => ['nullable', 'array'],
            'price_modifier_amounts.*' => ['integer'],
            'weight_modifier_grams' => ['sometimes', 'integer'],
            'sku_suffix' => ['nullable', 'string', 'max:32'],
            'sort' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
