<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Services;

use Modules\Catalog\Application\Data\OptionError;
use Modules\Catalog\Application\Data\OptionState;

final readonly class RuleOutcome
{
    /**
     * @param  list<OptionError>  $errors
     * @param  array<string, OptionState>  $states
     * @param  array<string, mixed>  $effectiveSelections  selection after dropping hidden options
     */
    public function __construct(
        public array $errors,
        public array $states,
        public array $effectiveSelections,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
