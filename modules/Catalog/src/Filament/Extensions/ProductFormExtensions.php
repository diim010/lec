<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Extensions;

use Closure;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Lets other modules add tabs (Pricing, Inventory, ...) to the product edit form without Catalog
 * knowing their models (docs/ux/admin-ia.md §3.8). A module registers from its plugin/provider boot:
 *
 *   ProductFormExtensions::tab(fn (): Tab => PricingProductTab::make(), sort: 20);
 *
 * A module that is disabled simply never registers, so its tab never appears.
 */
final class ProductFormExtensions
{
    /** @var array<string, array{factory: Closure(): Tab, sort: int}> */
    private static array $tabs = [];

    /**
     * @param  Closure(): Tab  $factory
     */
    public static function tab(Closure $factory, int $sort = 50, ?string $key = null): void
    {
        self::$tabs[$key ?? 'tab-'.count(self::$tabs)] = ['factory' => $factory, 'sort' => $sort];
    }

    /**
     * Registered tabs in ascending sort order (built lazily, once per form render).
     *
     * @return list<Tab>
     */
    public static function tabs(): array
    {
        $entries = self::$tabs;
        uasort($entries, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_values(array_map(fn (array $entry): Tab => ($entry['factory'])(), $entries));
    }

    public static function flush(): void
    {
        self::$tabs = [];
    }
}
