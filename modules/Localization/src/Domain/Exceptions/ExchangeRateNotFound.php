<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Exceptions;

use Modules\Core\Domain\Exceptions\DomainRuleViolation;

final class ExchangeRateNotFound extends DomainRuleViolation
{
    public static function for(string $from, string $to, \DateTimeInterface $at): self
    {
        return new self(
            "No exchange rate {$from}→{$to} valid at {$at->format(DATE_ATOM)}.",
            type: 'exchange_rate_not_found',
            status: 422,
            context: ['from' => $from, 'to' => $to, 'at' => $at->format(DATE_ATOM)],
        );
    }
}
