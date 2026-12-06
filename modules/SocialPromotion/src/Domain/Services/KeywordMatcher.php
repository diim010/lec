<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Services;

use Modules\SocialPromotion\Domain\ValueObjects\KeywordMatchResult;
use Normalizer;

/**
 * Deterministic keyword matching. Rules are plain arrays so the matcher can be
 * used with Eloquent rows, imported payloads and unit tests alike.
 *
 * @phpstan-type KeywordRule array{phrase?: mixed, normalized?: mixed, locale?: mixed, match_type?: mixed, intent?: mixed, weight?: mixed, id?: mixed}
 */
final class KeywordMatcher
{
    public static function normalize(string $phrase): string
    {
        $normalized = Normalizer::normalize($phrase, Normalizer::FORM_D);

        if ($normalized === false) {
            return '';
        }

        $lowered = mb_strtolower($normalized);
        $cleaned = (string) preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $lowered);

        return trim((string) preg_replace('/\s+/u', ' ', $cleaned));
    }

    /**
     * @param  list<KeywordRule>  $rules
     */
    public function match(array $rules, string $text, string $locale = 'en'): KeywordMatchResult
    {
        $normalizedText = self::normalize($text);
        $textTokens = $normalizedText === '' ? [] : explode(' ', $normalizedText);
        $winner = null;

        foreach ($rules as $index => $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $ruleLocale = (string) ($rule['locale'] ?? 'en');
            if ($ruleLocale !== $locale) {
                continue;
            }

            $intent = (string) ($rule['intent'] ?? 'include');
            $matchType = (string) ($rule['match_type'] ?? 'broad');
            $term = self::normalize((string) ($rule['normalized'] ?? $rule['phrase'] ?? ''));

            if ($term === '' || ! in_array($intent, ['include', 'negative'], true) || ! in_array($matchType, ['exact', 'phrase', 'broad'], true)) {
                continue;
            }

            if (! $this->matchesTerm($term, $matchType, $normalizedText, $textTokens)) {
                continue;
            }

            if ($intent === 'negative') {
                return new KeywordMatchResult(false, $index, $term, 0, -1);
            }

            $weight = max(0, min(1000, (int) ($rule['weight'] ?? 100)));
            $specificity = match ($matchType) {
                'exact' => 3,
                'phrase' => 2,
                default => 1,
            };
            $candidate = new KeywordMatchResult(true, $index, $term, $weight, $specificity);

            if ($winner === null || $this->outranks($candidate, $winner)) {
                $winner = $candidate;
            }
        }

        return $winner ?? new KeywordMatchResult(false);
    }

    private function outranks(KeywordMatchResult $candidate, KeywordMatchResult $current): bool
    {
        if ($candidate->specificity !== $current->specificity) {
            return $candidate->specificity > $current->specificity;
        }

        if ($candidate->score !== $current->score) {
            return $candidate->score > $current->score;
        }

        return $candidate->ruleIndex !== null && $current->ruleIndex !== null
            && $candidate->ruleIndex < $current->ruleIndex;
    }

    /**
     * @param  list<string>  $textTokens
     */
    private function matchesTerm(string $term, string $matchType, string $normalizedText, array $textTokens): bool
    {
        $termTokens = explode(' ', $term);

        return match ($matchType) {
            'exact' => $normalizedText === $term,
            'phrase' => $this->containsSequence($textTokens, $termTokens),
            'broad' => array_diff($termTokens, $textTokens) === [],
            default => false,
        };
    }

    /**
     * @param  list<string>  $haystack
     * @param  list<string>  $needle
     */
    private function containsSequence(array $haystack, array $needle): bool
    {
        if ($needle === [] || count($needle) > count($haystack)) {
            return false;
        }

        foreach (range(0, count($haystack) - count($needle)) as $offset) {
            if (array_slice($haystack, $offset, count($needle)) === $needle) {
                return true;
            }
        }

        return false;
    }
}
