<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\ValueObjects;

final readonly class KeywordMatchResult
{
    public function __construct(
        public bool $matched,
        public ?int $ruleIndex = null,
        public ?string $term = null,
        public int $score = 0,
        public int $specificity = 0,
    ) {}
}
