<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Roles\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Modules\Core\Authorization\PermissionRegistry;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;
use Modules\Identity\Support\PermissionLabel;
use Spatie\Permission\Models\Role;

/**
 * Permission matrix: one tab per module, a bulk-toggleable checkbox list per resource.
 * State lives under "permission_matrix.<Module>" and is synced by the page hooks.
 */
final class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('identity::roles.sections.role'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('identity::roles.fields.name'))
                            ->required()
                            ->maxLength(100)
                            ->unique(ignoreRecord: true)
                            ->alphaDash(),
                        TextInput::make('guard_name')
                            ->default('web')
                            ->hidden(),
                    ]),
                Tabs::make('permission_matrix_tabs')
                    ->label(__('identity::roles.fields.permissions'))
                    ->persistTabInQueryString()
                    ->tabs(self::moduleTabs()),
            ]);
    }

    /**
     * @return list<Tab>
     */
    private static function moduleTabs(): array
    {
        $tabs = [];

        foreach (app(PermissionRegistry::class)->grouped() as $module => $permissions) {
            $tabs[] = Tab::make($module)
                ->badge(fn (Get $get): ?int => count($get("permission_matrix.{$module}") ?? []) ?: null)
                ->schema([
                    CheckboxList::make("permission_matrix.{$module}")
                        ->hiddenLabel()
                        ->options(array_combine($permissions, array_map(PermissionLabel::for(...), $permissions)))
                        ->columns(['sm' => 2, 'xl' => 4])
                        ->gridDirection('row')
                        ->bulkToggleable()
                        // Permissions the editor does not hold are shown but locked (no escalation).
                        ->disableOptionWhen(fn (string $value): bool => ! self::grantable()->contains($value))
                        ->afterStateHydrated(function (CheckboxList $component, ?Role $record) use ($permissions): void {
                            $component->state($record?->permissions->pluck('name')->intersect($permissions)->sort()->values()->all() ?? []);
                        })
                        ->dehydrated(false),
                ]);
        }

        return $tabs;
    }

    /**
     * @return Collection<int, string>
     */
    private static function grantable(): Collection
    {
        $actor = auth()->user();

        return once(fn () => $actor instanceof User
            ? app(Authority::class)->grantable($actor)
            : collect());
    }
}
