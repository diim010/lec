<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\PlannedVariant;
use Modules\Catalog\Application\Data\VariantGenerationOptions;
use Modules\Catalog\Application\Data\VariantPlan;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Enums\VariantPlanStatus;
use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Domain\Services\CombinationPlanner;
use Modules\Catalog\Infrastructure\ProductOptionLoader;
use Modules\Core\Application\Action;

/**
 * Creates the variants of a configurable product from its variant-defining options.
 * Idempotent: a combination is identified by its hash, so a re-run only creates what is missing.
 * With dryRun it returns the plan (new / exists / excluded-by-rule) without touching the database.
 */
final class GenerateVariants extends Action
{
    public function __construct(
        private readonly ProductOptionLoader $loader,
        private readonly CombinationPlanner $planner,
    ) {}

    public function handle(Product $product, VariantGenerationOptions $options = new VariantGenerationOptions): VariantPlan
    {
        if ($product->type !== ProductType::Configurable) {
            throw CatalogRuleViolation::notConfigurable($product->type->value);
        }

        $variantOptions = array_values(array_filter(
            $this->loader->options($product),
            fn (OptionDefinition $o): bool => $o->affectsVariant && $o->values !== [],
        ));

        if ($variantOptions === []) {
            throw CatalogRuleViolation::noVariantOptions();
        }

        $planned = $this->planner->plan($variantOptions, $this->loader->rules($product));

        if ($options->dryRun) {
            return $this->classify($product, $planned, $variantOptions, dryRun: true);
        }

        return DB::transaction(function () use ($product, $variantOptions, $planned, $options): VariantPlan {
            // Serialise concurrent generators for one product.
            Product::query()->whereKey($product->id)->lockForUpdate()->first();

            $plan = $this->classify($product, $planned, $variantOptions, dryRun: false);
            $created = [];
            $final = [];
            $position = (int) ProductVariant::query()->where('product_id', $product->id)->max('position');
            $taken = [];

            foreach ($plan->combinations as $combination) {
                if ($combination->status !== VariantPlanStatus::New) {
                    $final[] = $combination;

                    continue;
                }

                $sku = $this->uniqueSku($product, $combination, $variantOptions, $options->skuTemplate, ++$position, $taken);
                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'combination_hash' => $combination->hash,
                    'is_default' => false,
                    'is_active' => $options->activate,
                    'position' => $position,
                ]);

                $attach = [];
                foreach ($variantOptions as $option) {
                    $attach[$combination->valueIds[$option->code]] = ['option_id' => $option->optionId];
                }
                $variant->optionValues()->attach($attach);

                $created[] = $variant->id;
                $final[] = $combination->with(VariantPlanStatus::New, $sku, $variant->id);
            }

            if ($options->deactivateOrphans && $plan->orphanVariantIds !== []) {
                ProductVariant::query()->whereKey($plan->orphanVariantIds)->update(['is_active' => false]);
            }

            return new VariantPlan($final, $plan->orphanVariantIds, $created, dryRun: false);
        });
    }

    /**
     * Marks combinations that already exist and lists variants whose combination is no longer valid.
     *
     * @param  list<PlannedVariant>  $planned
     * @param  list<OptionDefinition>  $variantOptions
     */
    private function classify(Product $product, array $planned, array $variantOptions, bool $dryRun): VariantPlan
    {
        $existing = ProductVariant::query()
            ->where('product_id', $product->id)
            ->where('is_default', false)
            ->get(['id', 'sku', 'combination_hash'])
            ->keyBy('combination_hash');

        $validHashes = [];
        $result = [];
        foreach ($planned as $combination) {
            if ($combination->status === VariantPlanStatus::Excluded) {
                $result[] = $combination;

                continue;
            }

            $validHashes[$combination->hash] = true;
            $match = $existing->get($combination->hash);
            $result[] = $match === null ? $combination : $combination->with(VariantPlanStatus::Exists, $match->sku, $match->id);
        }

        $orphans = $existing->reject(fn (ProductVariant $v): bool => isset($validHashes[$v->combination_hash]))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        return new VariantPlan($result, $orphans, [], $dryRun);
    }

    /**
     * @param  list<OptionDefinition>  $variantOptions
     * @param  array<string, true>  $taken  SKUs reserved earlier in this run
     */
    private function uniqueSku(Product $product, PlannedVariant $combination, array $variantOptions, string $template, int $number, array &$taken): string
    {
        $suffixes = [];
        $replace = ['{SKU}' => $product->sku, '{#}' => (string) $number];
        foreach ($variantOptions as $option) {
            $value = $option->value($combination->valueCodes[$option->code]);
            $suffix = $value?->skuSuffix ?: Str::upper(Str::slug((string) $value?->code, ''));
            $suffixes[] = ltrim((string) $suffix, '-');
            $replace['{'.$option->code.'}'] = ltrim((string) $suffix, '-');
        }
        $replace['{values}'] = implode('-', $suffixes);

        $base = Str::limit(trim(strtr($template, $replace), '-'), 60, '');
        $sku = $base;
        $i = 1;

        while (isset($taken[Str::upper($sku)]) || ProductVariant::query()->whereRaw('upper(sku) = ?', [Str::upper($sku)])->exists()) {
            $sku = Str::limit($base, 56, '').'-'.(++$i);
        }

        $taken[Str::upper($sku)] = true;

        return $sku;
    }
}
