<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\ValueObjects;

/**
 * Postcode matcher for tax zone members. Supported syntax (comma separated alternatives):
 *   "75*"          prefix / wildcard (* = any run, ? = one char)
 *   "190000-199999" inclusive range (numeric when both ends are numeric, otherwise lexicographic)
 *   "101000"       exact match
 * Comparison ignores case and spaces.
 */
final class PostcodePattern
{
    public static function matches(string $pattern, string $postcode): bool
    {
        $postcode = self::normalise($postcode);
        if ($postcode === '') {
            return false;
        }

        foreach (explode(',', $pattern) as $alternative) {
            $alternative = self::normalise($alternative);
            if ($alternative !== '' && self::matchesOne($alternative, $postcode)) {
                return true;
            }
        }

        return false;
    }

    private static function matchesOne(string $pattern, string $postcode): bool
    {
        if (preg_match('/^([A-Z0-9]+)-([A-Z0-9]+)$/', $pattern, $m) === 1) {
            return self::inRange($m[1], $m[2], $postcode);
        }

        $regex = '/^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '/')).'$/';

        return preg_match($regex, $postcode) === 1;
    }

    private static function inRange(string $from, string $to, string $postcode): bool
    {
        if (ctype_digit($from) && ctype_digit($to) && ctype_digit($postcode)) {
            if (strlen($postcode) !== strlen($from) && strlen($postcode) !== strlen($to)) {
                return false;
            }

            return (int) $postcode >= (int) $from && (int) $postcode <= (int) $to;
        }

        return strlen($postcode) === strlen($from) && strcmp($postcode, $from) >= 0 && strcmp($postcode, $to) <= 0;
    }

    private static function normalise(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $value));
    }
}
