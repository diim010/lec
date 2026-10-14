<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * An inventory business rule was refused (unknown variant, inactive warehouse, bad quantity...).
 */
class InventoryRuleViolation extends DomainRuleViolation
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, string $type = 'inventory-rule-violation', int $status = 422, array $context = [])
    {
        parent::__construct($message, $type, $status, $context);
    }
}
