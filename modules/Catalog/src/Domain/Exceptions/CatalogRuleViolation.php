<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Exceptions;

use Modules\Core\Domain\Exceptions\DomainRuleViolation;

final class CatalogRuleViolation extends DomainRuleViolation
{
    public static function tooManyCombinations(int $count, int $limit): self
    {
        return new self(
            __('catalog::errors.too_many_combinations', ['count' => $count, 'limit' => $limit]),
            type: 'too_many_combinations',
            status: 422,
            context: ['combinations' => $count, 'limit' => $limit],
        );
    }

    public static function notConfigurable(string $productType): self
    {
        return new self(__('catalog::errors.not_configurable', ['type' => $productType]), 'product_not_configurable');
    }

    public static function noVariantOptions(): self
    {
        return new self(__('catalog::errors.no_variant_options'), 'no_variant_options');
    }

    public static function invalidCondition(string $detail): self
    {
        return new self(__('catalog::errors.invalid_condition', ['detail' => $detail]), 'invalid_rule_condition');
    }
}
