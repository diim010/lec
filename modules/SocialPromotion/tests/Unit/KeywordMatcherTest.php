<?php

declare(strict_types=1);

use Modules\SocialPromotion\Domain\Services\KeywordMatcher;

it('normalizes unicode text deterministically', function () {
    expect(KeywordMatcher::normalize('  Café   LAUNCH!!  '))->toBe('cafe launch')
        ->and(KeywordMatcher::normalize(''))->toBe('');
});

it('lets negative keywords win over includes', function () {
    $matcher = new KeywordMatcher;

    $result = $matcher->match([
        ['phrase' => 'gift', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'broad', 'weight' => 900],
        ['phrase' => 'cheap gift', 'locale' => 'en', 'intent' => 'negative', 'match_type' => 'phrase'],
    ], 'A cheap gift for friends', 'en');

    expect($result->matched)->toBeFalse()
        ->and($result->term)->toBe('cheap gift');
});

it('ranks exact over phrase over broad', function () {
    $matcher = new KeywordMatcher;

    $broad = $matcher->match([
        ['phrase' => 'gift friends', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'broad', 'weight' => 1000],
        ['phrase' => 'gift', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'phrase', 'weight' => 1],
    ], 'A gift for friends', 'en');
    $exact = $matcher->match([
        ['phrase' => 'gift friends', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'broad', 'weight' => 1000],
        ['phrase' => 'gift', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'phrase', 'weight' => 1],
        ['phrase' => 'a gift for friends', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'exact', 'weight' => 1],
    ], 'A gift for friends', 'en');

    expect($broad->specificity)->toBe(2)
        ->and($exact->specificity)->toBe(3);
});

it('fails closed on locale mismatch and invalid rules', function () {
    $matcher = new KeywordMatcher;

    expect($matcher->match([
        ['phrase' => 'Gift', 'locale' => 'ru', 'intent' => 'include', 'match_type' => 'broad'],
        ['phrase' => 'Gift', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'unknown'],
        ['phrase' => 'Gift', 'locale' => 'en', 'intent' => 'unknown', 'match_type' => 'broad'],
    ], 'Gift', 'en')->matched)->toBeFalse();
});

it('does not match a phrase longer than the text', function () {
    $matcher = new KeywordMatcher;

    expect($matcher->match([
        ['phrase' => 'gift guide for friends', 'locale' => 'en', 'intent' => 'include', 'match_type' => 'phrase'],
    ], 'A gift', 'en')->matched)->toBeFalse();
});
