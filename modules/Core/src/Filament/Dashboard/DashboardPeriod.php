<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;

/**
 * The reporting window selected in the dashboard filters (docs/ux/admin-ia.md §4).
 * Splits the window into equal-length buckets (day / week / 30 days) so every widget
 * draws comparable series and sparklines with a single grouped query.
 */
final readonly class DashboardPeriod
{
    /** @var list<int> */
    public const PRESETS = [7, 30, 90, 365];

    public const DEFAULT_PRESET = 30;

    public const CUSTOM = 'custom';

    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /**
     * @param  array<string, mixed>|null  $filters  the dashboard page filters
     */
    public static function fromFilters(?array $filters, ?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now();
        $preset = (string) ($filters['period'] ?? self::DEFAULT_PRESET);

        if ($preset === self::CUSTOM && filled($filters['from'] ?? null)) {
            $start = CarbonImmutable::parse($filters['from'])->startOfDay();
            $end = filled($filters['to'] ?? null) ? CarbonImmutable::parse($filters['to'])->endOfDay() : $now->endOfDay();

            return $start->lessThanOrEqualTo($end) ? new self($start, $end) : new self($end->startOfDay(), $start->endOfDay());
        }

        $days = in_array((int) $preset, self::PRESETS, true) ? (int) $preset : self::DEFAULT_PRESET;

        return new self($now->subDays($days - 1)->startOfDay(), $now->endOfDay());
    }

    public function days(): int
    {
        return (int) ceil($this->start->diffInSeconds($this->end) / 86400);
    }

    /**
     * The window of the same length immediately before this one, for "vs previous period" deltas.
     */
    public function previous(): self
    {
        $end = $this->start->subMicrosecond();

        return new self($end->subDays($this->days())->addMicrosecond(), $end);
    }

    public function bucketDays(): int
    {
        return match (true) {
            $this->days() <= 31 => 1,
            $this->days() <= 180 => 7,
            default => 30,
        };
    }

    /**
     * @return list<CarbonImmutable> start of every bucket
     */
    public function buckets(): array
    {
        $buckets = [];

        for ($cursor = $this->start; $cursor->lessThanOrEqualTo($this->end); $cursor = $cursor->addDays($this->bucketDays())) {
            $buckets[] = $cursor;
        }

        return $buckets;
    }

    /**
     * @return list<string>
     */
    public function bucketLabels(): array
    {
        $format = $this->bucketDays() === 30 ? 'M Y' : 'd M';

        return array_map(fn (CarbonImmutable $bucket): string => $bucket->translatedFormat($format), $this->buckets());
    }

    /**
     * Row counts per bucket for a timestamp column, zero-filled, in one grouped query (PostgreSQL).
     *
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     * @return list<int>
     */
    public function countPerBucket(EloquentBuilder|QueryBuilder $query, string $column = 'created_at'): array
    {
        $seconds = $this->bucketDays() * 86400;

        /** @var array<int|string, int|string> $counts */
        $counts = (clone $query)
            ->whereBetween($column, [$this->start, $this->end])
            ->reorder()
            ->selectRaw("floor(extract(epoch from ({$column} - ?::timestamptz)) / ?)::int as bucket, count(*) as aggregate", [$this->start->toIso8601String(), $seconds])
            ->groupByRaw('1')
            ->pluck('aggregate', 'bucket')
            ->all();

        return array_map(fn (int $index): int => (int) ($counts[$index] ?? 0), array_keys($this->buckets()));
    }

    /**
     * Relative change against a previous value, or null when there is no baseline.
     */
    public static function change(int|float $current, int|float $previous): ?float
    {
        if ($previous == 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
