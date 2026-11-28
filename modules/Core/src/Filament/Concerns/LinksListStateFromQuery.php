<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Concerns;

/**
 * Lets dashboards and notifications deep-link into a list screen:
 * /admin/catalog/products?tab=draft and /admin/inventory/stock?tab=low&search=SIM-012.
 *
 * Filament keeps tabs, search and filters in Livewire state rather than the URL, so the
 * initial values are hydrated here from the query string. Values are validated against the
 * page's own tabs; search stays a plain bound parameter and never reaches raw SQL.
 */
trait LinksListStateFromQuery
{
    public function mount(): void
    {
        parent::mount();

        $tab = request()->query('tab');

        if (is_string($tab) && array_key_exists($tab, $this->getTabs())) {
            $this->activeTab = $tab;
        }

        $search = request()->query('search');

        if (is_string($search) && trim($search) !== '' && property_exists($this, 'tableSearch')) {
            $this->tableSearch = trim($search);
        }
    }
}
