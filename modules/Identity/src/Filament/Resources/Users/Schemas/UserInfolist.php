<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('identity::users.sections.profile'))
                    ->columnSpan(['lg' => 2])
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')->label(__('identity::users.fields.name')),
                        TextEntry::make('email')->label(__('identity::users.fields.email'))->copyable()->icon('heroicon-m-envelope'),
                        TextEntry::make('locale')->label(__('identity::users.fields.locale'))->placeholder('—'),
                        TextEntry::make('timezone')->label(__('identity::users.fields.timezone'))->placeholder(config('app.timezone')),
                    ]),
                Section::make(__('identity::users.sections.access'))
                    ->columnSpan(['lg' => 1])
                    ->schema([
                        IconEntry::make('is_active')->label(__('identity::users.fields.is_active'))->boolean(),
                        TextEntry::make('roles.name')->label(__('identity::users.fields.roles'))->badge()->placeholder('—'),
                        TextEntry::make('last_login_at')->label(__('identity::users.fields.last_login_at'))->since()->dateTimeTooltip()->placeholder(__('identity::users.placeholders.never')),
                        TextEntry::make('created_at')->label(__('identity::users.fields.created_at'))->dateTime(),
                    ]),
            ]);
    }
}
