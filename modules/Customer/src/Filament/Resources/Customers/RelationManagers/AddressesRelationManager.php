<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Customer\Application\Actions\DeleteAddress;
use Modules\Customer\Application\Actions\SaveAddress;
use Modules\Customer\Application\Actions\SetDefaultAddress;
use Modules\Customer\Domain\Enums\AddressType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Filament\Resources\Customers\Schemas\AddressForm;

final class AddressesRelationManager extends RelationManager
{
    protected static string $relationship = 'addresses';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedMapPin;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('customer::addresses.plural');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Customer && ! $ownerRecord->isAnonymized() && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    /**
     * Addresses are managed right from the customer card, not only on the edit page.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(AddressForm::components());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('label')
            ->modelLabel(__('customer::addresses.label'))
            ->pluralModelLabel(__('customer::addresses.plural'))
            ->defaultSort('id')
            ->columns([
                TextColumn::make('label')->label(__('customer::addresses.fields.label'))->placeholder('—')->weight('semibold')
                    ->description(fn (Address $record): string => trim($record->first_name.' '.$record->last_name.' '.$record->company)),
                TextColumn::make('line1')->label(__('customer::addresses.fields.address'))
                    ->state(fn (Address $record): string => $record->toSnapshot()->oneLine())->wrap(),
                TextColumn::make('country_code')->label(__('customer::addresses.fields.country'))->badge()->color('gray'),
                ToggleColumn::make('is_default_billing')->label(__('customer::addresses.fields.default_billing'))
                    ->updateStateUsing(fn (Address $record, bool $state): bool => SetDefaultAddress::make()->handle($record, AddressType::Billing, $state)->is_default_billing)
                    ->afterStateUpdated(fn (self $livewire) => $livewire->flushCachedTableRecords()),
                ToggleColumn::make('is_default_shipping')->label(__('customer::addresses.fields.default_shipping'))
                    ->updateStateUsing(fn (Address $record, bool $state): bool => SetDefaultAddress::make()->handle($record, AddressType::Shipping, $state)->is_default_shipping)
                    ->afterStateUpdated(fn (self $livewire) => $livewire->flushCachedTableRecords()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->modalWidth('3xl')
                    ->using(fn (array $data): Address => SaveAddress::make()->handle($this->customer(), $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('3xl')
                    ->using(fn (Address $record, array $data): Address => SaveAddress::make()->handle($this->customer(), $data, $record)),
                DeleteAction::make()
                    ->using(fn (Address $record) => DeleteAddress::make()->handle($record)),
            ])
            ->emptyStateIcon(Heroicon::OutlinedMapPin)
            ->emptyStateHeading(__('customer::addresses.empty.heading'))
            ->emptyStateDescription(__('customer::addresses.empty.description'));
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = $this->getOwnerRecord();

        return $customer;
    }
}
