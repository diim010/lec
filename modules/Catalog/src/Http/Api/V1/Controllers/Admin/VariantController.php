<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Data\PlannedVariant;
use Modules\Catalog\Application\Data\VariantGenerationOptions;
use Modules\Catalog\Domain\Enums\VariantPlanStatus;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Http\Api\V1\Resources\VariantResource;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

final class VariantController
{
    public function index(string $product): AnonymousResourceCollection
    {
        $model = Product::query()->where('public_id', $product)->firstOrFail();
        Gate::authorize('view', $model);

        return VariantResource::collection($model->variants()->with('optionValues')->get());
    }

    /**
     * POST /admin/products/{product}/variants/generate?dry_run=true
     */
    public function generate(Request $request, string $product): JsonResponse
    {
        $model = Product::query()->where('public_id', $product)->firstOrFail();
        Gate::authorize('update', $model);
        abort_unless(ResourcePolicy::check($request->user(), 'catalog.variants.generate'), 403);

        $data = $request->validate([
            'sku_template' => ['sometimes', 'string', 'max:120'],
            'activate' => ['sometimes', 'boolean'],
            'deactivate_orphans' => ['sometimes', 'boolean'],
        ]);

        $plan = GenerateVariants::make()->handle($model, new VariantGenerationOptions(
            skuTemplate: $data['sku_template'] ?? '{SKU}-{values}',
            activate: $data['activate'] ?? true,
            dryRun: $request->boolean('dry_run'),
            deactivateOrphans: $data['deactivate_orphans'] ?? false,
        ));

        return response()->json(['data' => [
            'dry_run' => $plan->dryRun,
            'summary' => [
                'new' => $plan->count(VariantPlanStatus::New),
                'exists' => $plan->count(VariantPlanStatus::Exists),
                'excluded' => $plan->count(VariantPlanStatus::Excluded),
                'orphans' => count($plan->orphanVariantIds),
            ],
            'combinations' => array_map(fn (PlannedVariant $c): array => [
                'label' => $c->label,
                'status' => $c->status->value,
                'reason' => $c->reason,
                'sku' => $c->sku,
                'options' => $c->valueCodes,
            ], $plan->combinations),
        ]], $plan->dryRun ? 200 : 201);
    }

    public function update(Request $request, string $variant): VariantResource
    {
        $model = ProductVariant::query()->where('public_id', $variant)->firstOrFail();
        Gate::authorize('update', $model);

        $model->update($this->validated($request, $model));

        return new VariantResource($model->refresh());
    }

    public function destroy(string $variant): Response
    {
        $model = ProductVariant::query()->where('public_id', $variant)->firstOrFail();
        Gate::authorize('delete', $model);

        if ($model->is_default) {
            throw new DomainRuleViolation(__('catalog::variants.errors.default_undeletable'), 'default_variant_undeletable', 409);
        }

        $model->delete();

        return response()->noContent();
    }

    /**
     * PATCH /admin/variants/bulk — up to 500 rows [{id, sku?, barcode?, is_active?, weight_grams?}].
     */
    public function bulk(Request $request): JsonResponse
    {
        abort_unless(ResourcePolicy::check($request->user(), 'catalog.variants.update'), 403);

        $data = $request->validate([
            'variants' => ['required', 'array', 'min:1', 'max:500'],
            'variants.*.id' => ['required', 'string', 'exists:catalog_product_variants,public_id'],
            'variants.*.sku' => ['sometimes', 'string', 'max:64'],
            'variants.*.barcode' => ['nullable', 'string', 'max:64'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'variants.*.weight_grams' => ['nullable', 'integer', 'min:0'],
        ]);

        $updated = DB::transaction(function () use ($data): int {
            $count = 0;
            foreach ($data['variants'] as $row) {
                $variant = ProductVariant::query()->where('public_id', $row['id'])->firstOrFail();
                Gate::authorize('update', $variant);
                if (isset($row['sku']) && ProductVariant::query()->whereRaw('upper(sku) = ?', [mb_strtoupper($row['sku'])])->whereKeyNot($variant->id)->exists()) {
                    throw new DomainRuleViolation(__('catalog::variants.errors.sku_taken', ['sku' => $row['sku']]), 'sku_taken', 409);
                }
                $variant->update(array_diff_key($row, ['id' => true]));
                $count++;
            }

            return $count;
        });

        return response()->json(['data' => ['updated' => $updated]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ProductVariant $variant): array
    {
        return $request->validate([
            'sku' => ['sometimes', 'string', 'max:64', function (string $attribute, mixed $value, \Closure $fail) use ($variant): void {
                if (ProductVariant::query()->whereRaw('upper(sku) = ?', [mb_strtoupper((string) $value)])->whereKeyNot($variant->id)->exists()) {
                    $fail(__('catalog::variants.errors.sku_taken', ['sku' => $value]));
                }
            }],
            'barcode' => ['nullable', 'string', 'max:64'],
            'name' => ['sometimes', 'array'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer'],
        ]);
    }
}
