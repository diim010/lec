<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceLists\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Pricing\Application\Actions\AssignPriceList;
use Modules\Pricing\Application\Data\AssignmentScope;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;
use Modules\Pricing\Filament\Support\PricingLookups;

/**
 * Who gets this price list: channels, customer groups, customers and companies. Several scopes in one row
 * narrow it (all must match); the most specific row wins, then the priority.
 */
final class AssignmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'assignments';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedUserGroup;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('pricing::assignments.title');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return $ownerRecord instanceof PriceList ? (string) $ownerRecord->assignments()->count() : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        $scopes = ['channel_id', 'customer_group_id', 'customer_id', 'company_id'];
        $others = fn (string $field): array => array_values(array_diff($scopes, [$field]));

        return $schema->components([
            Callout::make(__('pricing::assignments.callout.heading'))->description(__('pricing::assignments.callout.description'))->info(),
            Select::make('channel_id')
                ->label(__('pricing::assignments.fields.channel'))
                ->options(fn (): array => PricingLookups::channelOptions())
                ->searchable()
                ->disabled(fn (?PriceListAssignment $record): bool => $record !== null)
                ->dehydrated()
                ->requiredWithoutAll($others('channel_id')),
            Select::make('customer_group_id')
                ->label(__('pricing::assignments.fields.group'))
                ->options(fn (): array => PricingLookups::customerGroupOptions())
                ->searchable()
                ->disabled(fn (?PriceListAssignment $record): bool => $record !== null)
                ->dehydrated()
                ->requiredWithoutAll($others('customer_group_id')),
            Select::make('customer_id')
                ->label(__('pricing::assignments.fields.customer'))
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => PricingLookups::searchCustomers($search))
                ->getOptionLabelUsing(fn (mixed $value): ?string => PricingLookups::customerLabel((int) $value))
                ->disabled(fn (?PriceListAssignment $record): bool => $record !== null)
                ->dehydrated()
                ->requiredWithoutAll($others('customer_id')),
            TextInput::make('company_id')
                ->label(__('pricing::assignments.fields.company'))
                ->numeric()->integer()->minValue(1)
                ->disabled(fn (?PriceListAssignment $record): bool => $record !== null)
                ->dehydrated()
                ->requiredWithoutAll($others('company_id'))
                ->helperText(__('pricing::assignments.hints.company')),
            TextInput::make('priority')
                ->label(__('pricing::assignments.fields.priority'))
                ->numeric()->integer()->default(0)->minValue(-32768)->maxValue(32767)->required()
                ->helperText(__('pricing::assignments.hints.priority')),
        ]);
    }

    public function table(Table $table): Table
    {
        $channels = PricingLookups::channelOptions();
        $groups = PricingLookups::customerGroupOptions();

        return $table
            ->recordTitleAttribute('id')
            ->modelLabel(__('pricing::assignments.label'))
            ->pluralModelLabel(__('pricing::assignments.plural'))
            ->defaultSort('priority', 'desc')
            ->columns([
                TextColumn::make('scope')
                    ->label(__('pricing::assignments.fields.scope'))
                    ->state(fn (PriceListAssignment $record): array => array_values(array_filter([
                        $record->company_id !== null ? __('pricing::assignments.scope.company', ['id' => $record->company_id]) : null,
                        $record->customer_id !== null ? __('pricing::assignments.scope.customer', ['name' => PricingLookups::customerLabel($record->customer_id) ?? '#'.$record->customer_id]) : null,
                        $record->customer_group_id !== null ? __('pricing::assignments.scope.group', ['name' => $groups[$record->customer_group_id] ?? '#'.$record->customer_group_id]) : null,
                        $record->channel_id !== null ? __('pricing::assignments.scope.channel', ['name' => $channels[$record->channel_id] ?? '#'.$record->channel_id]) : null,
                    ])))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('specificity')
                    ->label(__('pricing::assignments.fields.specificity'))
                    ->state(fn (PriceListAssignment $record): int => $record->specificity())
                    ->alignCenter()
                    ->tooltip(__('pricing::assignments.hints.specificity'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('priority')->label(__('pricing::assignments.fields.priority'))->alignCenter()->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('pricing::assignments.actions.add'))
                    ->using(function (array $data): Model {
                        /** @var PriceList $list */
                        $list = $this->getOwnerRecord();

                        return AssignPriceList::make()->handle($list, new AssignmentScope(
                            channelId: filled($data['channel_id'] ?? null) ? (int) $data['channel_id'] : null,
                            customerGroupId: filled($data['customer_group_id'] ?? null) ? (int) $data['customer_group_id'] : null,
                            customerId: filled($data['customer_id'] ?? null) ? (int) $data['customer_id'] : null,
                            companyId: filled($data['company_id'] ?? null) ? (int) $data['company_id'] : null,
                        ), (int) ($data['priority'] ?? 0));
                    }),
            ])
            ->recordActions([
                EditAction::make()->using(function (PriceListAssignment $record, array $data): Model {
                    $record->update(['priority' => (int) $data['priority']]);

                    return $record;
                }),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading(__('pricing::assignments.empty.heading'))
            ->emptyStateDescription(__('pricing::assignments.empty.description'))
            ->emptyStateActions([CreateAction::make()->label(__('pricing::assignments.actions.add'))]);
    }
}
