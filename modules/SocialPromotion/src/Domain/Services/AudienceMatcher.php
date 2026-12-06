<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Services;

use Modules\SocialPromotion\Domain\ValueObjects\AudienceDecision;

/**
 * Fail-closed audience rules. Customer data arrives as scalar values from the
 * authorized resolver; no Eloquent models or PII leave this layer.
 */
final class AudienceMatcher
{
    /**
     * @param  array{is_active?: mixed, consent_required?: mixed, locale?: mixed, segment_codes?: mixed, include_keywords?: mixed, negative_keywords?: mixed}  $audience
     * @param  array{consent?: mixed, locale?: mixed, segments?: mixed, keywords?: mixed}  $candidate
     */
    public function matches(array $audience, array $candidate): AudienceDecision
    {
        if (($audience['is_active'] ?? true) === false) {
            return new AudienceDecision(false, ['audience_inactive']);
        }

        $audienceLocale = (string) ($audience['locale'] ?? 'en');
        $candidateLocale = (string) ($candidate['locale'] ?? $audienceLocale);
        if ($audienceLocale !== $candidateLocale) {
            return new AudienceDecision(false, ['locale_mismatch']);
        }

        if (($audience['consent_required'] ?? true) === true && ($candidate['consent'] ?? false) !== true) {
            return new AudienceDecision(false, ['consent_required']);
        }

        $segments = $this->strings($audience['segment_codes'] ?? []);
        if ($segments !== [] && array_intersect($segments, $this->strings($candidate['segments'] ?? [])) === []) {
            return new AudienceDecision(false, ['no_segment_match']);
        }

        $matcher = new KeywordMatcher;
        $candidateText = implode(' ', $this->strings($candidate['keywords'] ?? []));

        $negativeRules = array_map(
            static fn (string $keyword): array => [
                'phrase' => $keyword,
                'locale' => $audienceLocale,
                'intent' => 'negative',
                'match_type' => 'broad',
            ],
            $this->strings($audience['negative_keywords'] ?? []),
        );
        $negativeResult = $matcher->match($negativeRules, $candidateText, $audienceLocale);
        if ($negativeResult->ruleIndex !== null) {
            return new AudienceDecision(false, ['negative_keyword']);
        }

        $includeRules = array_map(
            static fn (string $keyword): array => [
                'phrase' => $keyword,
                'locale' => $audienceLocale,
                'intent' => 'include',
                'match_type' => 'broad',
            ],
            $this->strings($audience['include_keywords'] ?? []),
        );
        if ($includeRules !== [] && ! $matcher->match($includeRules, $candidateText, $audienceLocale)->matched) {
            return new AudienceDecision(false, ['no_keyword_match']);
        }

        return new AudienceDecision(true, ['eligible']);
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null,
            $values,
        )));
    }
}
