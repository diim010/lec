<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard\Attention;

use Illuminate\Support\Collection;
use Modules\Core\Filament\Dashboard\DashboardPeriod;
use Modules\Core\Modules\ModuleRegistry;
use Modules\Core\Modules\ModuleServiceProvider;

/**
 * Collects attention items from every enabled module. The feed is intentionally read-only and
 * capped by the widget: it is a triage shortlist, not a replacement for the module screens.
 */
final class AttentionFeed
{
    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return Collection<int, AttentionItem>
     */
    public function items(DashboardPeriod $period): Collection
    {
        return collect($this->visibleSources())
            ->flatMap(fn (AttentionSource $source): array => iterator_to_array($source->items($period), preserve_keys: false))
            ->unique(fn (AttentionItem $item): string => $item->id)
            ->sort(fn (AttentionItem $a, AttentionItem $b): int => [
                $a->priority,
                $a->timestamp?->getTimestamp() ?? PHP_INT_MAX,
            ] <=> [
                $b->priority,
                $b->timestamp?->getTimestamp() ?? PHP_INT_MAX,
            ])
            ->values();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function records(DashboardPeriod $period, int $limit = 8): array
    {
        return $this->items($period)
            ->take($limit)
            ->mapWithKeys(fn (AttentionItem $item): array => [$item->id => $item->toRecord()])
            ->all();
    }

    /**
     * Whether the current user may see at least one registered source. The dashboard uses
     * this to hide the whole feed instead of rendering an empty table for every role.
     */
    public function hasVisibleSources(): bool
    {
        return $this->visibleSources() !== [];
    }

    /**
     * @return list<AttentionSource>
     */
    private function visibleSources(): array
    {
        $sources = [];

        foreach ($this->modules->enabled() as $module) {
            $provider = app()->getProvider($module->provider);

            if (! $provider instanceof ModuleServiceProvider) {
                continue;
            }

            foreach ($provider->attentionSources() as $source) {
                $instance = app($source);

                if ($instance instanceof AttentionSource && $instance->canView()) {
                    $sources[] = $instance;
                }
            }
        }

        return $sources;
    }
}
