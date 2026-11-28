<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Dashboard;

use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Product;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Core\Filament\Dashboard\DashboardPeriod;

/**
 * Read model for the catalog health widget. Kept out of the Livewire component so the
 * numbers can be asserted without rendering the dashboard.
 */
final readonly class CatalogHealthSnapshot
{
    /**
     * @param  list<int>  $newPerBucket
     */
    public function __construct(
        public int $total,
        public int $active,
        public int $drafts,
        public int $added,
        public int $missingTranslations,
        public ?string $missingLocale,
        public array $newPerBucket,
    ) {}

    public static function for(DashboardPeriod $period): self
    {
        $counts = Product::query()
            ->selectRaw(
                'count(*) as total, count(*) filter (where status = ?) as active, count(*) filter (where status = ?) as drafts',
                [ProductStatus::Active->value, ProductStatus::Draft->value],
            )
            ->first();

        $locales = app(LocaleProvider::class);
        $missingLocale = collect($locales->active())
            ->first(fn (string $locale): bool => $locale !== $locales->default());

        $missingTranslations = $missingLocale === null
            ? 0
            : Product::query()->whereRaw("coalesce(name->>?, '') = ''", [$missingLocale])->count();

        return new self(
            total: (int) $counts->total,
            active: (int) $counts->active,
            drafts: (int) $counts->drafts,
            added: Product::query()->whereBetween('created_at', [$period->start, $period->end])->count(),
            missingTranslations: $missingTranslations,
            missingLocale: $missingLocale,
            newPerBucket: $period->countPerBucket(Product::query()),
        );
    }

    public function activeShare(): int
    {
        return $this->total === 0 ? 0 : (int) round($this->active / $this->total * 100);
    }
}
