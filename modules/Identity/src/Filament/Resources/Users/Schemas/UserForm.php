<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users\Schemas;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;

final class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Grid::make(1)
                    ->columnSpan(['lg' => 2])
                    ->schema([
                        Section::make(__('identity::users.sections.profile'))
                            ->icon('heroicon-o-identification')
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->label(__('identity::users.fields.name'))
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('email')
                                    ->label(__('identity::users.fields.email'))
                                    ->email()
                                    ->required()
                                    ->unique(ignoreRecord: true)
                                    ->maxLength(255),
                                Select::make('locale')
                                    ->label(__('identity::users.fields.locale'))
                                    ->options(['ru' => 'Русский', 'en' => 'English'])
                                    ->placeholder(__('identity::users.placeholders.default')),
                                Select::make('timezone')
                                    ->label(__('identity::users.fields.timezone'))
                                    ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                                    ->searchable()
                                    ->placeholder(config('app.timezone')),
                            ]),
                        Section::make(__('identity::users.sections.security'))
                            ->icon('heroicon-o-lock-closed')
                            ->description(__('identity::users.hints.password'))
                            // On edit the password is only changed occasionally; keep the profile above the fold.
                            ->collapsible()
                            ->collapsed(fn (string $operation): bool => $operation === 'edit')
                            ->columns(2)
                            ->schema([
                                TextInput::make('password')
                                    ->label(__('identity::users.fields.password'))
                                    ->password()
                                    ->revealable()
                                    ->rule('min:12')
                                    ->required(fn (string $operation): bool => $operation === 'create')
                                    ->dehydrated(fn (?string $state): bool => filled($state))
                                    ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                                    ->confirmed(),
                                TextInput::make('password_confirmation')
                                    ->label(__('identity::users.fields.password_confirmation'))
                                    ->password()
                                    ->revealable()
                                    ->dehydrated(false),
                            ]),
                    ]),
                Grid::make(1)
                    ->columnSpan(['lg' => 1])
                    ->schema([
                        Section::make(__('identity::users.sections.access'))
                            ->icon('heroicon-o-shield-check')
                            ->schema([
                                Toggle::make('is_active')
                                    ->label(__('identity::users.fields.is_active'))
                                    ->helperText(__('identity::users.hints.is_active'))
                                    ->default(true),
                                Select::make('roles')
                                    ->label(__('identity::users.fields.roles'))
                                    ->helperText(__('identity::users.hints.roles'))
                                    ->relationship(
                                        'roles',
                                        'name',
                                        modifyQueryUsing: fn (Builder $query): Builder => $query->whereKey(self::assignableRoleIds()),
                                    )
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    // Server-side guard: never trust option lists alone.
                                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                        if (array_diff(array_map('intval', (array) $value), self::assignableRoleIds()) !== []) {
                                            $fail(__('identity::users.errors.role_not_assignable'));
                                        }
                                    }),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return list<int>
     */
    private static function assignableRoleIds(): array
    {
        $actor = auth()->user();

        return $actor instanceof User ? app(Authority::class)->assignableRoleIds($actor) : [];
    }
}
