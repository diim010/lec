<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\ValueObjects;

/**
 * Deterministic, explainable estimate. Reach is never a measured value: it is
 * derived from audience size, channel multiplier and keyword relevance.
 */
final readonly class ReachForecast
{
    /**
     * @param  array{audience_size: int, reach_factor: int, keyword_score: int, frequency: int, base: int, boost_percent: int}  $breakdown
     */
    public function __construct(
        public int $estimatedReach,
        public int $impressions,
        public int $score,
        public array $breakdown,
    ) {}
}
