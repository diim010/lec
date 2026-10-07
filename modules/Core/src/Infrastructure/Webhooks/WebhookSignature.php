<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

/**
 * Signature: "t=<unix>,v1=<hex hmac-sha256(secret, "<t>.<body>")>".
 * Receivers must reject timestamps older than 5 minutes (replay protection).
 */
final class WebhookSignature
{
    public static function sign(string $secret, string $body, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $secret, string $body, string $header, int $tolerance = 300): bool
    {
        parse_str(str_replace(',', '&', $header), $parts);
        $timestamp = (int) ($parts['t'] ?? 0);

        if (abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        return hash_equals(self::sign($secret, $body, $timestamp), $header);
    }
}
