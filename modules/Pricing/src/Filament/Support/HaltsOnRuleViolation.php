<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Support;

use Closure;
use Filament\Notifications\Notification;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * For Filament pages and actions: turns a domain rule violation of a pricing Action into a
 * notification and halts the form submission instead of a server error.
 */
trait HaltsOnRuleViolation
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function guardRules(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (DomainRuleViolation $violation) {
            Notification::make()->danger()->title($violation->getMessage())->send();

            $this->halt();

            throw $violation;
        }
    }
}
