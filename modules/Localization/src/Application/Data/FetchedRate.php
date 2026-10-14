<?php

declare(strict_types=1);

namespace Modules\Localization\Application\Data;

/**
 * 1 {base} = {rate} {quote}.
 */
final readonly class FetchedRate
{
    public function __construct(
        public string $base,
        public string $quote,
        public string $rate,
    ) {}
}
