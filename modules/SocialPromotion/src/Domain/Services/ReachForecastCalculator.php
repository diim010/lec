<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Services;

use Modules\SocialPromotion\Domain\ValueObjects\ReachForecast;

/**
 * Reach is an estimate, never a measured count. The formula is intentionally
 * simple and integer-only so two marketer sessions forecast the same number.
 */
final class ReachForecastCalculator
{
    public function forecast(
        int $audienceSize,
        int $reachFactorBasisPoints,
        int $keywordScore,
        int $frequency = 1,
    ): ReachForecast {
        $audience = max(0, min($audienceSize, 100_000_000));
        $factor = max(0, min($reachFactorBasisPoints, 1000));
        $score = max(0, min($keywordScore, 1000));
        $posts = max(1, min($frequency, 10));

        $base = intdiv($audience * $factor, 100);
        $boostPercent = 100 + min($score, 100);
        $reach = intdiv($base * $boostPercent, 100);
        $impressions = min($reach * $posts, 1_000_000_000);

        return new ReachForecast(
            estimatedReach: $reach,
            impressions: $impressions,
            score: min(100, intdiv($score * $factor, 100)),
            breakdown: [
                'audience_size' => $audience,
                'reach_factor' => $factor,
                'keyword_score' => $score,
                'frequency' => $posts,
                'base' => $base,
                'boost_percent' => $boostPercent,
            ],
        );
    }
}
