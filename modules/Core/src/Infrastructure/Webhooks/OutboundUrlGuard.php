<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

/**
 * SSRF guard for outbound calls to admin-configured URLs (webhooks, integrations).
 *
 *  - Only http(s) (https in production), no credentials in the URL.
 *  - Every resolved address is checked against an explicit CIDR denylist (private, loopback,
 *    link-local/cloud metadata, CGNAT incl. 100.100.100.200, benchmarking, multicast, reserved).
 *    IPv4 embedded in IPv6 (mapped ::ffff:, NAT64 64:ff9b::/96, 6to4 2002::/16) is unwrapped first.
 *  - vet() returns the vetted IPs so the HTTP client can be pinned to them (CURLOPT_RESOLVE),
 *    which defeats DNS rebinding between the check and the request.
 */
final class OutboundUrlGuard
{
    private const DENY_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
    ];

    private const DENY_V6 = [
        '::/128', '::1/128', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8', '2001:db8::/32', '100::/64', '2001::/32',
    ];

    public static function check(string $url, ?bool $requireHttps = null): ?string
    {
        return self::vet($url, $requireHttps)['error'];
    }

    /**
     * @return array{error: ?string, host: ?string, port: ?int, ips: list<string>}
     */
    public static function vet(string $url, ?bool $requireHttps = null): array
    {
        $requireHttps ??= app()->isProduction();
        $fail = fn (string $error): array => ['error' => $error, 'host' => null, 'port' => null, 'ips' => []];
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return $fail('Invalid URL.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, $requireHttps ? ['https'] : ['https', 'http'], true)) {
            return $fail($requireHttps ? 'Only https:// URLs are allowed.' : 'Only http(s) URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return $fail('Credentials in URLs are not allowed.');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (in_array($host, (array) config('webhooks.allowed_hosts', []), true)) {
            return ['error' => null, 'host' => $host, 'port' => $port, 'ips' => []];
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if ($ips === []) {
            return $fail('Host could not be resolved.');
        }

        foreach ($ips as $ip) {
            if (self::isDenied($ip)) {
                return $fail('URL points to a private or reserved network address.');
            }
        }

        return ['error' => null, 'host' => $host, 'port' => $port, 'ips' => $ips];
    }

    public static function isDenied(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true;
        }

        if (strlen($packed) === 16 && ($v4 = self::embeddedIpv4($packed)) !== null) {
            return self::isDenied($v4);
        }

        foreach (strlen($packed) === 4 ? self::DENY_V4 : self::DENY_V6 as $cidr) {
            if (self::inCidr($packed, $cidr)) {
                return true;
            }
        }

        return false;
    }

    private static function embeddedIpv4(string $packed): ?string
    {
        $hex = bin2hex($packed);

        return match (true) {
            str_starts_with($hex, '00000000000000000000ffff') => inet_ntop(substr($packed, 12, 4)) ?: null, // ::ffff:a.b.c.d
            str_starts_with($hex, '0064ff9b0000000000000000') => inet_ntop(substr($packed, 12, 4)) ?: null, // NAT64
            str_starts_with($hex, '2002') => inet_ntop(substr($packed, 2, 4)) ?: null,                       // 6to4
            str_starts_with($hex, '000000000000000000000000') => inet_ntop(substr($packed, 12, 4)) ?: null, // ::a.b.c.d (deprecated)
            default => null,
        };
    }

    private static function inCidr(string $packed, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netPacked = inet_pton($net);
        if ($netPacked === false || strlen($netPacked) !== strlen($packed)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($packed, 0, $bytes) !== substr($netPacked, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($netPacked[$bytes]) & $mask);
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_unique(array_filter(array_map(fn (array $r): ?string => $r['ip'] ?? $r['ipv6'] ?? null, $records))));
    }
}
