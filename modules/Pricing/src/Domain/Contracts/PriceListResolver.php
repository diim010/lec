<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Contracts;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Application\Data\PriceListData;

interface PriceListResolver
{
    /**
     * The price list that applies to the context: assignments by specificity (company > customer >
     * customer group > channel) then priority, preferring lists in the context currency; otherwise
     * the default (unassigned retail) list.
     *
     * @throws DomainRuleViolation when the installation has no usable list
     */
    public function resolve(CommerceContext $context): PriceListData;
}
