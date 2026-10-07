<?php

declare(strict_types=1);

namespace Modules\Core\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every API error as RFC 9457 "application/problem+json" (ADR-0008):
 * { type, title, status, code, detail?, instance, trace_id, errors? }.
 * Never leaks model classes, ids or exception messages for 404/403/5xx.
 */
final class ProblemDetails
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return self::fromThrowable($e, $request);
        });
    }

    public static function fromThrowable(Throwable $e, Request $request): JsonResponse
    {
        // Laravel converts these before rendering; look at the original cause.
        $cause = $e->getPrevious() instanceof ModelNotFoundException || $e->getPrevious() instanceof AuthorizationException
            ? $e->getPrevious()
            : $e;

        [$status, $code, $title, $detail, $extra] = match (true) {
            $cause instanceof ValidationException => [422, 'validation_failed', 'The given data was invalid.', null, ['errors' => $cause->errors()]],
            $cause instanceof AuthenticationException => [401, 'unauthenticated', 'Unauthenticated.', null, []],
            $cause instanceof AuthorizationException => [403, 'forbidden', 'This action is unauthorized.', null, []],
            $cause instanceof ModelNotFoundException => [404, 'not_found', 'Resource not found.', null, []],
            $cause instanceof ThrottleRequestsException => [429, 'rate_limited', 'Too many requests.', null, []],
            $cause instanceof DomainRuleViolation => [$cause->status, $cause->type, $cause->getMessage(), null, $cause->context === [] ? [] : ['context' => $cause->context]],
            $cause instanceof HttpExceptionInterface => self::http($cause),
            default => [500, 'server_error', 'Server error.', null, config('app.debug') ? ['debug' => ['message' => $e->getMessage(), 'exception' => $e::class]] : []],
        };

        $headers = ['Content-Type' => 'application/problem+json'];
        if ($e instanceof HttpExceptionInterface) {
            $headers = [...$e->getHeaders(), ...$headers];
        }

        return new JsonResponse(array_filter([
            'type' => url('/docs/problems/'.str_replace('_', '-', $code)),
            'title' => $title,
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
            'instance' => $request->getRequestUri(),
            'trace_id' => $request->headers->get('X-Request-Id') ?: (string) Str::uuid(),
            ...$extra,
        ], fn (mixed $v): bool => $v !== null), $status, $headers);
    }

    /**
     * @return array{int, string, string, ?string, array<string, mixed>}
     */
    private static function http(HttpExceptionInterface $e): array
    {
        $status = $e->getStatusCode();
        $generic = JsonResponse::$statusTexts[$status] ?? 'Error';
        $code = match ($status) {
            400 => 'bad_request', 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found',
            405 => 'method_not_allowed', 409 => 'conflict', 422 => 'unprocessable', 429 => 'rate_limited',
            default => 'http_'.$status,
        };

        // abort(4xx, 'message') messages are written by us and safe to expose as detail;
        // 404/403 and 5xx keep generic titles only.
        $detail = $status < 500 && ! in_array($status, [403, 404], true) && $e->getMessage() !== '' ? $e->getMessage() : null;

        return [$status, $code, $generic, $detail, []];
    }
}
