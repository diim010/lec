<?php

declare(strict_types=1);

namespace Modules\Marketing\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Core\Domain\Money\Money;
use Modules\Marketing\Application\Data\AdjustmentData;
use Modules\Marketing\Application\Data\CartSnapshotData;
use Modules\Marketing\Application\Data\PromotionEvaluationData;
use Modules\Marketing\Domain\Enums\PromotionActionType;
use Modules\Marketing\Domain\Enums\PromotionMatchMode;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Domain\Services\PromotionConditionEvaluator;

/**
 * The single canonical promotion calculation (ADR-0011). Deterministic order:
 * priority ASC, id ASC. No Eloquent outside this action — all input is a snapshot DTO.
 */
final class EvaluatePromotions extends Action
{
    public function __construct(private readonly PromotionConditionEvaluator $evaluator) {}

    public function handle(CartSnapshotData $cart, bool $dryRun = false): PromotionEvaluationData
    {
        $promotions = Promotion::query()->active()
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $adjustments = [];
        $breakdown = [];
        $appliedIds = [];
        $discount = Money::zero($cart->subtotal->currency);

        foreach ($promotions as $promotion) {
            $conditions = is_array($promotion->conditions) ? $promotion->conditions : [];
            $matchMode = $promotion->match_mode instanceof PromotionMatchMode
                ? $promotion->match_mode->value
                : (string) $promotion->match_mode;

            if (! $this->evaluator->matches($conditions, $matchMode, $cart)) {
                continue;
            }

            // Non-stackable promotion is exclusive: once applied, nothing else applies.
            if ($appliedIds !== [] && (! $promotion->is_stackable || ! $this->allAppliedStackable($appliedIds))) {
                continue;
            }

            $actions = is_array($promotion->actions) ? $promotion->actions : [];
            foreach ($actions as $action) {
                $adjustment = $this->makeAdjustment($action, $promotion, $cart->subtotal);

                if ($adjustment === null) {
                    continue;
                }

                $adjustments[] = $adjustment;
                $breakdown[] = sprintf('%s: %s −%s', $promotion->code, $adjustment->type, $adjustment->amount->minor);
                $discount = $discount->plus($adjustment->amount);
            }

            if ($actions !== []) {
                $appliedIds[] = $promotion->id;
            }

            if ($promotion->stop_further_rules) {
                break;
            }
        }

        return new PromotionEvaluationData(
            adjustments: $adjustments,
            appliedPromotionIds: $appliedIds,
            breakdown: $breakdown,
            discountTotal: $discount,
            isDryRun: $dryRun,
        );
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function makeAdjustment(array $action, Promotion $promotion, Money $subtotal): ?AdjustmentData
    {
        $type = isset($action['type']) ? PromotionActionType::tryFrom((string) $action['type']) : null;

        if ($type === null) {
            return null;
        }

        return match ($type) {
            PromotionActionType::PercentOff => new AdjustmentData(
                type: $type->value,
                amount: $subtotal->percentage((string) ($action['value'] ?? '0')),
                promotionId: $promotion->id,
                promotionCode: $promotion->code,
            ),
            PromotionActionType::FixedOff => $this->fixedAdjustment($action, $promotion, $subtotal->currency),
            PromotionActionType::FreeShipping => new AdjustmentData(
                type: $type->value,
                amount: Money::zero($subtotal->currency),
                promotionId: $promotion->id,
                promotionCode: $promotion->code,
                freeShipping: true,
            ),
        };
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function fixedAdjustment(array $action, Promotion $promotion, string $currency): ?AdjustmentData
    {
        $amounts = $action['amounts'] ?? null;

        if (! is_array($amounts) || ! isset($amounts[$currency])) {
            return null;
        }

        return new AdjustmentData(
            type: PromotionActionType::FixedOff->value,
            amount: Money::of((string) $amounts[$currency], $currency),
            promotionId: $promotion->id,
            promotionCode: $promotion->code,
        );
    }

    /**
     * @param  list<int>  $appliedIds
     */
    private function allAppliedStackable(array $appliedIds): bool
    {
        return Promotion::query()
            ->whereKey($appliedIds)
            ->where('is_stackable', false)
            ->doesntExist();
    }
}
