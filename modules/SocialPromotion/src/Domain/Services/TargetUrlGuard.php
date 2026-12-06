<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Services;

/**
 * Redirect targets come from admin input, so the host is checked against an
 * explicit allowlist. Protocol-relative URLs, credentials and non-HTTP schemes
 * are rejected before a link can ever be resolved by the public endpoint.
 */
final class TargetUrlGuard
{
    /**
     * @param  list<string>  $allowedHosts
     */
    public function __construct(private readonly array $allowedHosts) {}

    public function allows(string $url): bool
    {
        if ($this->allowedHosts === [] || str_starts_with($url, '//')) {
            return false;
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        return in_array(strtolower((string) $parts['host']), $this->allowedHosts, true);
    }
}
