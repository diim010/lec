<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\NavigationGroup;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Filament\Resources\Users\Pages\CreateUser;
use Modules\Identity\Filament\Resources\Users\Pages\EditUser;
use Modules\Identity\Filament\Resources\Users\Pages\ListUsers;
use Modules\Identity\Filament\Resources\Users\Pages\ViewUser;
use Modules\Identity\Filament\Resources\Users\RelationManagers\TokensRelationManager;
use Modules\Identity\Filament\Resources\Users\Schemas\UserForm;
use Modules\Identity\Filament\Resources\Users\Schemas\UserInfolist;
use Modules\Identity\Filament\Resources\Users\Tables\UsersTable;
use UnitEnum;

final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Users;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('identity::users.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('identity::users.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            TokensRelationManager::class,
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var User $record */
        return [__('identity::users.fields.email') => $record->email];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
