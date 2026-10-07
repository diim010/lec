<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key support for unsafe requests (orders, payments), ADR-0008.
 *
 *  - Scope: token id / user id, or client IP for guests — keys never collide across callers.
 *  - The lock is taken BEFORE the replay lookup and the lookup is repeated under the lock,
 *    so two concurrent requests with one key can never both execute.
 *  - Only successful (2xx) responses are stored; a failed attempt may be retried with the same key.
 *  - Same key + different payload → 422; same key while the first is running → 409.
 *
 * Storage is the cache store (Redis in production) with a 24h TTL; see ADR-0008 addendum.
 */
final class EnsureIdempotency
{
    private const TTL_SECONDS = 86400;

    private const LOCK_SECONDS = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || ! in_array($request->method(), ['POST', 'PATCH'], true)) {
            return $next($request);
        }

        abort_if($key === '' || strlen($key) > 255, 400, 'Idempotency-Key must be 1-255 characters.');

        $scope = 'idempotency:'.hash('sha256', $this->caller($request).'|'.$key);
        $fingerprint = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        $lock = Cache::lock($scope.':lock', self::LOCK_SECONDS);
        abort_unless($lock->get(), 409, 'A request with this Idempotency-Key is in progress.');

        try {
            if (is_array($stored = Cache::get($scope))) {
                abort_if($stored['fingerprint'] !== $fingerprint, 422, 'Idempotency-Key was already used with a different payload.');

                return response($stored['body'], $stored['status'], [...$stored['headers'], 'Idempotent-Replayed' => 'true']);
            }

            $response = $next($request);

            if ($response->isSuccessful()) {
                Cache::put($scope, [
                    'fingerprint' => $fingerprint,
                    'status' => $response->getStatusCode(),
                    'body' => $response->getContent(),
                    'headers' => array_filter(['Content-Type' => $response->headers->get('Content-Type'), 'Location' => $response->headers->get('Location')]),
                ], self::TTL_SECONDS);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function caller(Request $request): string
    {
        $user = $request->user();

        if ($user === null) {
            return 'ip:'.$request->ip();
        }

        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        return $token !== null && isset($token->id) ? 'token:'.$token->id : 'user:'.$user->getAuthIdentifier();
    }
}
