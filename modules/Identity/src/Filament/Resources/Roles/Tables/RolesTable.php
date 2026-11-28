<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Roles\Tables;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Authorization\Roles;
use Spatie\Permission\Models\Role;

final class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['permissions', 'users']))
            ->defaultSort('name')
            ->persistSortInSession()
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('name')
                    ->label(__('identity::roles.fields.name'))
                    ->badge()
                    ->color(fn (Role $record): string => $record->name === Roles::SUPER_ADMIN ? 'danger' : 'primary')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('permissions_count')
                    ->label(__('identity::roles.fields.permissions'))
                    ->state(fn (Role $record): string => $record->name === Roles::SUPER_ADMIN ? __('identity::roles.all_permissions') : (string) $record->permissions_count)
                    ->alignCenter(),
                TextColumn::make('users_count')
                    ->label(__('identity::roles.fields.users'))
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('updated_at')->label(__('identity::users.fields.updated_at'))->since()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading(__('identity::roles.empty.heading'))
            ->emptyStateDescription(__('identity::roles.empty.description'))
            ->emptyStateActions([
                CreateAction::make(),
            ]);
    }
}
