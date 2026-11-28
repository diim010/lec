<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\ValueObjects;

final readonly class AudienceDecision
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public bool $eligible,
        public array $reasons,
    ) {}
}
