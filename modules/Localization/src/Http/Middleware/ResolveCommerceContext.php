<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Context\ContextResolver;
use Modules\Localization\Domain\Contracts\ChannelDirectory;
use Modules\Localization\Domain\Enums\TaxMode;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the CommerceContext for storefront API requests (ADR-0009):
 * channel = X-Channel header → Host → default; locale = ?locale / Accept-Language within the
 * channel's locales; currency = ?currency / X-Currency within the channel's currencies.
 * Echoes the effective values in Content-Language / X-Currency / X-Channel response headers.
 */
final class ResolveCommerceContext
{
    public function __construct(
        private readonly ChannelDirectory $channels,
        private readonly ContextResolver $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $channel = ($code = $request->header('X-Channel')) !== null
            ? ($this->channels->findByCode($code) ?? abort(404, "Unknown channel [{$code}]."))
            : ($this->channels->findByHostname($request->getHost()) ?? $this->channels->default());

        $locale = $this->negotiateLocale($request, $channel->locales) ?? $channel->defaultLocale;

        $requestedCurrency = strtoupper((string) ($request->query('currency') ?? $request->header('X-Currency', '')));
        if ($requestedCurrency !== '' && ! $channel->supportsCurrency($requestedCurrency)) {
            abort(422, "Currency [{$requestedCurrency}] is not available in channel [{$channel->code}].");
        }

        $this->context->set(new CommerceContext(
            locale: $locale,
            currency: $requestedCurrency !== '' ? $requestedCurrency : $channel->defaultCurrency,
            channelId: $channel->id,
            pricesIncludeTax: $channel->taxMode === TaxMode::Inclusive,
        ));

        $response = $next($request);

        $response->headers->set('Content-Language', $locale);
        $response->headers->set('X-Channel', $channel->code);
        $response->headers->set('X-Currency', $this->context->current()->currency);
        $response->headers->set('Vary', 'Accept-Language, X-Currency, X-Channel', false);

        return $response;
    }

    /**
     * ?locale wins; otherwise the first Accept-Language entry the channel supports
     * (exact "de-AT", then its language "de"). Null when nothing matches.
     *
     * @param  list<string>  $supported
     */
    private function negotiateLocale(Request $request, array $supported): ?string
    {
        $candidates = array_filter([(string) $request->query('locale', ''), ...$request->getLanguages()]);

        foreach ($candidates as $candidate) {
            $candidate = str_replace('_', '-', $candidate);
            foreach ([$candidate, strtolower(explode('-', $candidate)[0])] as $option) {
                if (in_array($option, $supported, true)) {
                    return $option;
                }
            }
        }

        return null;
    }
}
