<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard\Attention;

use Carbon\CarbonInterface;

/**
 * One actionable row of the dashboard's "needs attention" feed. A module builds these from
 * its own domain (stock shortages, stale drafts, approvals, overdue invoices...) and the
 * dashboard never needs to know which models produced them.
 */
final readonly class AttentionItem
{
    public function __construct(
        public string $id,
        public string $type,
        public string $title,
        public string $detail,
        public string $color,
        public int $priority,
        public ?string $metric = null,
        public ?string $url = null,
        public ?CarbonInterface $timestamp = null,
    ) {}

    /**
     * @return array{type: string, title: string, detail: string, color: string, metric: ?string, url: ?string, timestamp: ?CarbonInterface}
     */
    public function toRecord(): array
    {
        return [
            'type' => $this->type,
            'title' => $this->title,
            'detail' => $this->detail,
            'color' => $this->color,
            'metric' => $this->metric,
            'url' => $this->url,
            'timestamp' => $this->timestamp,
        ];
    }
}
