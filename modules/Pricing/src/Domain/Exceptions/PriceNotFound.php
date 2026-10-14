<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Exceptions;

use Modules\Core\Domain\Exceptions\DomainRuleViolation;

final class PriceNotFound extends DomainRuleViolation
{
    public static function forVariant(int $variantId, string $currency): self
    {
        return new self(
            __('pricing::errors.price_not_found', ['variant' => $variantId, 'currency' => $currency]),
            type: 'price-not-found',
            status: 422,
            context: ['variant_id' => $variantId, 'currency' => $currency],
        );
    }
}
