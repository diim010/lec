<?php

declare(strict_types=1);

use Modules\SocialPromotion\Domain\Services\AudienceMatcher;

$audience = [
    'is_active' => true,
    'locale' => 'en',
    'consent_required' => true,
    'segment_codes' => ['vip'],
    'include_keywords' => ['Gift'],
    'negative_keywords' => ['cheap'],
];

it('allows eligible consented candidates', function () use ($audience) {
    $decision = (new AudienceMatcher)->matches($audience, [
        'consent' => true,
        'locale' => 'en',
        'segments' => ['vip', 'newsletter'],
        'keywords' => ['gift guide'],
    ]);

    expect($decision->eligible)->toBeTrue()->and($decision->reasons)->toBe(['eligible']);
});

it('fails closed on consent, locale, segment and negative keyword', function () use ($audience) {
    $matcher = new AudienceMatcher;

    expect($matcher->matches($audience, ['consent' => false])->reasons)->toContain('consent_required')
        ->and($matcher->matches($audience, ['consent' => true, 'locale' => 'ru'])->reasons)->toContain('locale_mismatch')
        ->and($matcher->matches($audience, ['consent' => true])->reasons)->toContain('no_segment_match')
        ->and($matcher->matches($audience, ['consent' => true, 'segments' => ['vip'], 'keywords' => ['gift cheap']])->reasons)->toContain('negative_keyword');
});

it('rejects inactive audiences', function () use ($audience) {
    $decision = (new AudienceMatcher)->matches([...$audience, 'is_active' => false], ['consent' => true]);

    expect($decision->eligible)->toBeFalse()->and($decision->reasons)->toBe(['audience_inactive']);
});
