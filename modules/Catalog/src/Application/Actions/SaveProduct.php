<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Domain\Models\Product;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Creates or updates a product, its category links and (for simple/service) the default variant.
 */
final class SaveProduct extends Action
{
    public function __construct(private readonly EnsureDefaultVariant $defaultVariant) {}

    /**
     * @param  array<string, mixed>  $data  Product fillable attributes
     * @param  list<int>|null  $categoryIds  null leaves categories untouched; the first id becomes primary
     */
    public function handle(?Product $product, array $data, ?array $categoryIds = null): Product
    {
        return DB::transaction(function () use ($product, $data, $categoryIds): Product {
            $product ??= new Product;

            if ($product->exists && isset($data['type']) && (string) ($data['type'] instanceof \BackedEnum ? $data['type']->value : $data['type']) !== $product->type->value) {
                throw new DomainRuleViolation(__('catalog::errors.type_immutable'), 'product_type_immutable');
            }

            $product->fill($data);
            $this->fillSlugs($product);
            $product->save();

            $this->defaultVariant->handle($product);

            if ($categoryIds !== null) {
                $sync = [];
                foreach (array_values(array_unique($categoryIds)) as $i => $categoryId) {
                    $sync[$categoryId] = ['position' => $i, 'is_primary' => $i === 0];
                }
                $product->categories()->sync($sync);
            }

            return $product->refresh();
        });
    }

    /**
     * Fills missing per-locale slugs from the name and keeps them unique among products.
     */
    private function fillSlugs(Product $product): void
    {
        $slugs = $product->getTranslations('slug');

        foreach ($product->getTranslations('name') as $locale => $name) {
            if (blank($name) || filled($slugs[$locale] ?? null)) {
                continue;
            }

            $base = Str::slug((string) $name) ?: Str::lower($product->sku);
            $slug = $base;
            $i = 1;
            while (Product::query()->withTrashed()->whereRaw('slug->>? = ?', [$locale, $slug])->when($product->exists, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
                $slug = $base.'-'.(++$i);
            }
            $slugs[$locale] = $slug;
        }

        $product->setTranslations('slug', $slugs);
    }
}
