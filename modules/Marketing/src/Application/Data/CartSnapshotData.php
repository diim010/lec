<?php

declare(strict_types=1);

namespace Modules\Marketing\Application\Data;

use Modules\Core\Domain\Money\Money;

/**
 * Read-only snapshot passed to the promotion engine. No Eloquent models, no framework state.
 */
final readonly class CartSnapshotData
{
    /**
     * @param  list<CartLineData>  $lines
     * @param  list<int>  $segmentIds
     * @param  list<string>  $couponCodes
     * @param  array<string, mixed>  $attributes  channel/attribution context
     */
    public function __construct(
        public string $key,
        public Money $subtotal,
        public array $lines = [],
        public ?int $customerId = null,
        public ?int $customerGroupId = null,
        public ?int $channelId = null,
        public array $segmentIds = [],
        public array $couponCodes = [],
        public array $attributes = [],
        public bool $isFirstOrder = false,
    ) {}
}
