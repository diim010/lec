<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use Illuminate\Pipeline\Pipeline;
use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Domain\Contracts\PriceCalculationStage;

/**
 * Runs the stages tagged `pricing.calculation.stages` in ascending priority (PRC-004).
 * Ties keep registration order, so the run is deterministic.
 */
final class PriceCalculationPipeline
{
    /** @var list<PriceCalculationStage> */
    private array $stages;

    /**
     * @param  iterable<PriceCalculationStage>  $stages
     */
    public function __construct(iterable $stages)
    {
        $indexed = [];
        foreach ($stages as $index => $stage) {
            $indexed[] = [$stage->priority(), $index, $stage];
        }

        usort($indexed, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $this->stages = array_map(fn (array $entry): PriceCalculationStage => $entry[2], $indexed);
    }

    /**
     * @return list<PriceCalculationStage>
     */
    public function stages(): array
    {
        return $this->stages;
    }

    public function run(PriceCalculation $calculation): PriceCalculation
    {
        /** @var PriceCalculation */
        return (new Pipeline(app()))->send($calculation)->through($this->stages)->via('handle')->thenReturn();
    }
}
