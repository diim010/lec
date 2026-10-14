<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Contracts;

use DateTimeInterface;
use Modules\Localization\Application\Data\FetchedRate;

/**
 * Source of exchange rates (central bank feeds, paid APIs). Tagged "localization.rate_providers".
 */
interface ExchangeRateProvider
{
    public function source(): string;

    /** Base currency of the feed (RUB for CBR, EUR for ECB). */
    public function base(): string;

    /**
     * @return list<FetchedRate>
     */
    public function fetch(DateTimeInterface $date): array;
}
