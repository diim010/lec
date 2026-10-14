<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

/**
 * The requested change would take on-hand below what is reserved (or below zero) and the
 * stock item does not allow backorders. Always 409: the request is valid, the state is not.
 */
final class InsufficientStock extends InventoryRuleViolation
{
    public function __construct(string $available, string $requested)
    {
        parent::__construct(
            __('inventory::errors.insufficient_stock', ['available' => $available, 'requested' => $requested]),
            'insufficient_stock',
            409,
            ['available' => $available, 'requested' => $requested],
        );
    }
}
