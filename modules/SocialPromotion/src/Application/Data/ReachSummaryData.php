<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Data;

/**
 * Public read model for dashboards and API consumers. Null means "not measured",
 * never zero — an absent provider feed must not be reported as zero reach.
 */
final readonly class ReachSummaryData
{
    public function __construct(
        public int $periodDays,
        public ?int $reach,
        public ?int $impressions,
        public int $clicks,
        public ?int $engagements,
        public ?float $ctr,
    ) {}

    /**
     * @return array{
     *     period_days: int,
     *     reach: int|null,
     *     impressions: int|null,
     *     clicks: int,
     *     engagements: int|null,
     *     ctr: float|null
     * }
     */
    public function toArray(): array
    {
        return [
            'period_days' => $this->periodDays,
            'reach' => $this->reach,
            'impressions' => $this->impressions,
            'clicks' => $this->clicks,
            'engagements' => $this->engagements,
            'ctr' => $this->ctr,
        ];
    }
}
