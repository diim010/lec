<?php

declare(strict_types=1);

namespace Modules\Marketing\Infrastructure;

use Modules\Core\Domain\Money\Money;
use Modules\Customer\Domain\Contracts\CustomerDirectory;
use Modules\Marketing\Application\Data\CartSnapshotData;
use Modules\Marketing\Domain\Contracts\SegmentMembership;
use Modules\Marketing\Domain\Models\Segment;
use Modules\Marketing\Domain\Services\PromotionConditionEvaluator;

/**
 * Evaluates active segments from the customer's public read model.
 * No Eloquent from Customer is imported (ADR-0001).
 */
final class EloquentSegmentMembership implements SegmentMembership
{
    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly PromotionConditionEvaluator $evaluator,
    ) {}

    public function segmentsOf(int $customerId): array
    {
        $customer = $this->customers->find($customerId);

        if ($customer === null) {
            return [];
        }

        $snapshot = new CartSnapshotData(
            key: 'customer:'.$customerId,
            subtotal: Money::zero($customer->currency ?: 'RUB'),
            customerId: $customerId,
            customerGroupId: $customer->groupId,
            attributes: [
                'customer_type' => $customer->type instanceof \BackedEnum ? $customer->type->value : (string) $customer->type,
                'accepts_marketing' => $customer->acceptsMarketing,
            ],
        );

        return Segment::query()
            ->where('is_active', true)
            ->get()
            ->filter(function (Segment $segment) use ($snapshot): bool {
                $conditions = is_array($segment->conditions) ? $segment->conditions : [];

                return $this->evaluator->matches($conditions, 'all', $snapshot);
            })
            ->modelKeys();
    }
}
