<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\CustomerGroups;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\Clusters\CustomersCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Filament\Resources\CustomerGroups\Pages\ManageCustomerGroups;

final class CustomerGroupResource extends Resource
{
    protected static ?string $model = CustomerGroup::class;

    protected static ?string $cluster = CustomersCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('customer::groups.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer::groups.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label(__('customer::groups.fields.code'))->required()->maxLength(64)->alphaDash()
                ->unique(ignoreRecord: true)->disabledOn('edit')
                ->helperText(__('customer::groups.hints.code')),
            TranslatableTabs::make('name_translations')
                ->fields(fn (string $locale, bool $isDefault) => [
                    TextInput::make("name.{$locale}")->label(__('customer::groups.fields.name'))->required($isDefault)->maxLength(150),
                ])
                ->tracked(['name']),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Toggle::make('is_b2b')->label(__('customer::groups.fields.is_b2b'))->helperText(__('customer::groups.hints.is_b2b')),
                Toggle::make('is_default')->label(__('customer::groups.fields.is_default'))->helperText(__('customer::groups.hints.is_default'))
                    ->disabled(fn (?CustomerGroup $record): bool => (bool) $record?->is_default),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['customers' => fn (Builder $q) => $q->withoutGlobalScope(SoftDeletingScope::class)]))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('customer::groups.fields.code'))->badge()->searchable(),
                TextColumn::make('name')->label(__('customer::groups.fields.name'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                IconColumn::make('is_b2b')->label(__('customer::groups.fields.is_b2b'))->boolean()->alignCenter(),
                IconColumn::make('is_default')->label(__('customer::groups.fields.is_default'))->boolean()->trueIcon(Heroicon::Star)->falseIcon(null)->trueColor('primary')->alignCenter(),
                TextColumn::make('customers_count')->label(__('customer::groups.fields.customers'))->badge()->color('gray')->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make()
                    ->hidden(fn (CustomerGroup $record): bool => $record->is_default || $record->customers_count > 0)
                    ->modalDescription(__('customer::groups.delete_description')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUserCircle)
            ->emptyStateHeading(__('customer::groups.empty.heading'))
            ->emptyStateDescription(__('customer::groups.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCustomerGroups::route('/')];
    }
}
