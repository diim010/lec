<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Tables;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Customer\Application\Actions\UpdateCustomer;
use Modules\Customer\Domain\Enums\CustomerStatus;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Filament\Resources\Customers\Actions\RestoreCustomerActions;
use Modules\Customer\Filament\Resources\Customers\CustomerResource;
use Modules\Customer\Filament\Resources\Customers\Schemas\CustomerForm;

final class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('group'))
            ->defaultSort('created_at', 'desc')
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->persistSearchInSession()
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('full_name')->label(__('customer::customers.fields.name'))
                    ->weight('semibold')
                    ->description(fn (Customer $record): string => $record->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->scopes(['search' => $search]))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction))
                    ->copyable(),
                TextColumn::make('type')->label(__('customer::customers.fields.type'))->badge(),
                TextColumn::make('group.name')->label(__('customer::customers.fields.group'))->badge()->color('gray')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('group_id', $direction)),
                TextColumn::make('status')->label(__('customer::customers.fields.status'))->badge(),
                TextColumn::make('phone')->label(__('customer::customers.fields.phone'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('accepts_marketing')->label(__('customer::customers.fields.accepts_marketing'))->boolean()->alignCenter()
                    ->tooltip(fn (Customer $record): ?string => $record->marketing_consent_at?->isoFormat('LLL')),
                TextColumn::make('created_at')->label(__('customer::customers.fields.created_at'))->since()->dateTimeTooltip()->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('customer::customers.fields.type'))->options(CustomerType::class),
                SelectFilter::make('group_id')->label(__('customer::customers.fields.group'))
                    ->options(fn (): array => CustomerForm::groupOptions())->multiple(),
                SelectFilter::make('status')->label(__('customer::customers.fields.status'))->options(CustomerStatus::class)
                    ->query(fn (Builder $query, array $data): Builder => match (CustomerStatus::tryFrom((string) ($data['value'] ?? ''))) {
                        CustomerStatus::Active => $query->whereNull('anonymized_at')->where('is_active', true),
                        CustomerStatus::Inactive => $query->whereNull('anonymized_at')->where('is_active', false),
                        CustomerStatus::Anonymized => $query->whereNotNull('anonymized_at'),
                        null => $query,
                    }),
                TernaryFilter::make('accepts_marketing')->label(__('customer::customers.fields.accepts_marketing')),
                TrashedFilter::make(),
            ])
            // No ->deferFilters() here: the directory is small and the group/type
            // filters are one-click navigation — an Apply step would only add a click.
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make(),
                    RestoreCustomerActions::single(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    RestoreCustomerActions::bulk(),
                    BulkAction::make('changeGroup')
                        ->label(__('customer::customers.actions.change_group'))
                        ->icon(Heroicon::OutlinedTag)
                        ->authorize('updateAny')
                        ->schema([
                            Select::make('group_id')->label(__('customer::customers.fields.group'))
                                ->options(fn (): array => CustomerForm::groupOptions())->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $updated = 0;

                            /** @var Collection<int, Customer> $records */
                            foreach ($records as $customer) {
                                if (! $customer->isAnonymized()) {
                                    UpdateCustomer::make()->handle($customer, ['group_id' => $data['group_id']]);
                                    $updated++;
                                }
                            }

                            Notification::make()->success()->title(__('customer::customers.notifications.group_changed', ['count' => $updated]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUsers)
            ->emptyStateHeading(__('customer::customers.empty.heading'))
            ->emptyStateDescription(__('customer::customers.empty.description'))
            ->emptyStateActions([
                Action::make('create')->label(__('customer::customers.actions.create'))->icon(Heroicon::OutlinedPlus)
                    ->url(fn (): string => CustomerResource::getUrl('create'))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('create', Customer::class)),
            ]);
    }
}
