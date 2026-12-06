<?php

declare(strict_types=1);

use Modules\SocialPromotion\Domain\Services\ReachForecastCalculator;

it('produces a deterministic integer forecast', function () {
    $forecast = (new ReachForecastCalculator)->forecast(1000, 80, 25, 2);

    expect($forecast->estimatedReach)->toBe(1000)
        ->and($forecast->impressions)->toBe(2000)
        ->and($forecast->score)->toBe(20)
        ->and($forecast->breakdown)->toHaveKeys(['audience_size', 'reach_factor', 'keyword_score', 'frequency', 'base', 'boost_percent']);
});

it('clamps hostile inputs', function () {
    $forecast = (new ReachForecastCalculator)->forecast(-10, 9999, 9999, -3);

    expect($forecast->estimatedReach)->toBe(0)
        ->and($forecast->breakdown['audience_size'])->toBe(0)
        ->and($forecast->breakdown['reach_factor'])->toBe(1000)
        ->and($forecast->breakdown['frequency'])->toBe(1);
});
