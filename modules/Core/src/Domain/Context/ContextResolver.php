<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Context;

/**
 * Holds the Context for the current request/job. Default is built from config;
 * the Localization module replaces it per request (channel, Accept-Language, X-Currency).
 */
final class ContextResolver
{
    private ?CommerceContext $current = null;

    public function current(): CommerceContext
    {
        return $this->current ??= new CommerceContext(
            locale: app()->getLocale(),
            currency: (string) config('app.base_currency', 'RUB'),
        );
    }

    public function set(CommerceContext $context): void
    {
        $this->current = $context;
        app()->setLocale($context->locale);
    }
}
