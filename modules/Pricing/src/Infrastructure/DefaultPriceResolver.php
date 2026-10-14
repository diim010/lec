<?php

declare(strict_types=1);

namespace Modules\Pricing\Infrastructure;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Application\Calculation\PriceCalculationPipeline;
use Modules\Pricing\Application\Calculation\PriceListSelector;
use Modules\Pricing\Application\Calculation\PricingDataLoader;
use Modules\Pricing\Application\Calculation\Quantity;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Application\Data\PriceRequest;
use Modules\Pricing\Application\Data\PriceResult;
use Modules\Pricing\Domain\Contracts\PriceResolver;
use Modules\Pricing\Domain\Exceptions\PriceNotFound;

/**
 * Selects the list once per call, bulk-loads prices and rules, then runs the stage pipeline per
 * line — the number of queries does not grow with the number of lines.
 */
final class DefaultPriceResolver implements PriceResolver
{
    public function __construct(
        private readonly PriceListSelector $lists,
        private readonly PricingDataLoader $loader,
        private readonly PriceCalculationPipeline $pipeline,
    ) {}

    public function price(PriceRequest $request, CommerceContext $context): PriceResult
    {
        return $this->priceMany([$request], $context)[$request->key]
            ?? throw PriceNotFound::forVariant($request->variantId, $context->currency);
    }

    /**
     * @param  bool  $trace  record the per-stage trace into the results (admin simulator)
     */
    public function priceMany(array $requests, CommerceContext $context, bool $trace = false): array
    {
        if ($requests === []) {
            return [];
        }

        foreach ($requests as $request) {
            if (! Quantity::isValid($request->quantity)) {
                throw new DomainRuleViolation(__('pricing::errors.invalid_quantity'), 'invalid-quantity', 422);
            }
        }

        $list = $this->lists->resolve($context);
        $data = $this->loader->load($list, array_map(fn (PriceRequest $r): int => $r->variantId, $requests));
        $results = [];

        foreach ($requests as $request) {
            $calculation = $this->pipeline->run(new PriceCalculation($request, $context, $list, $data, $trace));

            if ($calculation->unit === null) {
                continue;
            }

            $results[$request->key] = new PriceResult(
                unitPrice: $calculation->unit,
                originalUnitPrice: $calculation->original ?? $calculation->unit,
                compareAtPrice: $calculation->compareAt,
                taxMode: $list->taxMode,
                priceListId: $list->id,
                appliedRules: $calculation->appliedRules,
                converted: $calculation->converted,
                rate: $calculation->rate,
                trace: $calculation->trace,
                priceListPublicId: $list->publicId,
            );
        }

        return $results;
    }
}
