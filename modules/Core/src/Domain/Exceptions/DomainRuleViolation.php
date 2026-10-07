<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Exceptions;

use RuntimeException;

/**
 * A business rule was violated (credit limit exceeded, invalid state transition...).
 * Rendered as 409/422 problem details by the API and as a notification in Filament.
 */
class DomainRuleViolation extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $message,
        public readonly string $type = 'domain-rule-violation',
        public readonly int $status = 422,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }
}
