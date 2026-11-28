<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Dashboard;

use Modules\Core\Filament\Dashboard\DashboardPeriod;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Customer;

/**
 * Read model for the customer widgets: base composition, acquisition in the selected period
 * and the current group split. Group labels are resolved with the module's translation.
 */
final readonly class CustomerSnapshot
{
    /**
     * @param  list<int>  $newPerBucket
     */
    public function __construct(
        public int $total,
        public int $persons,
        public int $businesses,
        public int $marketing,
        public int $new,
        public int $previousNew,
        public array $newPerBucket,
    ) {}

    public static function for(DashboardPeriod $period): self
    {
        $counts = Customer::query()
            ->selectRaw(
                'count(*) as total,
                 count(*) filter (where type = ?) as persons,
                 count(*) filter (where type = ?) as businesses,
                 count(*) filter (where accepts_marketing) as marketing',
                [CustomerType::Person->value, CustomerType::Business->value],
            )
            ->first();

        $previous = $period->previous();

        return new self(
            total: (int) $counts->total,
            persons: (int) $counts->persons,
            businesses: (int) $counts->businesses,
            marketing: (int) $counts->marketing,
            new: Customer::query()->whereBetween('created_at', [$period->start, $period->end])->count(),
            previousNew: Customer::query()->whereBetween('created_at', [$previous->start, $previous->end])->count(),
            newPerBucket: $period->countPerBucket(Customer::query()),
        );
    }

    /**
     * Current distribution across customer groups, largest segment first.
     *
     * @return list<array{label: string, count: int}>
     */
    public static function groups(): array
    {
        return Customer::query()
            ->selectRaw('group_id, count(*) as aggregate')
            ->with('group:id,code,name')
            ->groupBy('group_id')
            ->orderByDesc('aggregate')
            ->get()
            ->map(fn (Customer $row): array => [
                'label' => trim((string) ($row->group?->name ?? '')) ?: __('customer::dashboard.no_group'),
                'count' => (int) $row->aggregate,
            ])
            ->values()
            ->all();
    }

    public function businessShare(): int
    {
        return $this->total === 0 ? 0 : (int) round($this->businesses / $this->total * 100);
    }

    public function marketingShare(): int
    {
        return $this->total === 0 ? 0 : (int) round($this->marketing / $this->total * 100);
    }
}
