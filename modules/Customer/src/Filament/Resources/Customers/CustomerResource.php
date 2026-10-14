<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\Clusters\CustomersCluster;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Filament\Resources\Customers\Pages\CreateCustomer;
use Modules\Customer\Filament\Resources\Customers\Pages\EditCustomer;
use Modules\Customer\Filament\Resources\Customers\Pages\ListCustomers;
use Modules\Customer\Filament\Resources\Customers\Pages\ViewCustomer;
use Modules\Customer\Filament\Resources\Customers\RelationManagers\AddressesRelationManager;
use Modules\Customer\Filament\Resources\Customers\Schemas\CustomerForm;
use Modules\Customer\Filament\Resources\Customers\Schemas\CustomerInfolist;
use Modules\Customer\Filament\Resources\Customers\Tables\CustomersTable;

final class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $cluster = CustomersCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Users;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getModelLabel(): string
    {
        return __('customer::customers.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer::customers.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Customer ? $record->full_name : null;
    }

    public static function form(Schema $schema): Schema
    {
        return CustomerForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CustomerInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [AddressesRelationManager::class];
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['email', 'phone', 'last_name'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof Customer ? $record->full_name : '';
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Customer $record */
        return array_filter([
            __('customer::customers.fields.email') => $record->email,
            __('customer::customers.fields.phone') => $record->phone,
            __('customer::customers.fields.group') => $record->group?->name,
        ]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('group');
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
