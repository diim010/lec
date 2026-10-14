<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Actions;

use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Publish / archive / back to draft. Publishing requires a name in the default locale and at
 * least one active variant (configurable products need generated variants).
 */
final class ChangeProductStatus extends Action
{
    public function handle(Product $product, ProductStatus $status): Product
    {
        if ($status === ProductStatus::Active) {
            $this->assertPublishable($product);
            $product->published_at ??= now();
        }

        $product->status = $status;
        $product->save();

        return $product;
    }

    private function assertPublishable(Product $product): void
    {
        if (blank($product->getTranslation('name', app(LocaleProvider::class)->default(), false))) {
            throw new DomainRuleViolation(__('catalog::errors.publish_needs_name'), 'product_not_publishable');
        }

        $hasSellable = $product->variants()->where('is_active', true)->exists();
        if (! $hasSellable && $product->type !== ProductType::Bundle) {
            throw new DomainRuleViolation(__('catalog::errors.publish_needs_variants'), 'product_not_publishable');
        }
    }
}
