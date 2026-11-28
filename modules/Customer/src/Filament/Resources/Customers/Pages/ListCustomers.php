<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Concerns\LinksListStateFromQuery;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;

final class ListCustomers extends ListRecords
{
    use LinksListStateFromQuery;

    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        // Counts load after the page paints (--deferBadge), so switching to a
        // customer list never waits on four COUNT queries.
        return [
            'all' => Tab::make(__('customer::customers.tabs.all')),
            'persons' => Tab::make(__('customer::customers.tabs.persons'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', CustomerType::Person))
                ->badge(fn (): int => Customer::query()->where('type', CustomerType::Person)->count())
                ->deferBadge(),
            'businesses' => Tab::make(__('customer::customers.tabs.businesses'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', CustomerType::Business))
                ->badge(fn (): int => Customer::query()->where('type', CustomerType::Business)->count())
                ->deferBadge(),
            'marketing' => Tab::make(__('customer::customers.tabs.marketing'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('accepts_marketing', true))
                ->badge(fn (): int => Customer::query()->where('accepts_marketing', true)->count())
                ->badgeColor('success')
                ->deferBadge(),
        ];
    }
}
