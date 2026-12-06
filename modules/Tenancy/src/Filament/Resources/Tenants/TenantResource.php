<?php

declare(strict_types=1);

namespace Modules\Tenancy\Filament\Resources\Tenants;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\NavigationGroup;
use Modules\Tenancy\Domain\Models\Tenant;
use Modules\Tenancy\Domain\Rules\CaseInsensitiveUnique;
use Modules\Tenancy\Domain\Rules\ValidDomain;
use Modules\Tenancy\Domain\Rules\ValidSubdomain;
use Modules\Tenancy\Filament\Resources\Tenants\Pages\ManageTenants;
use UnitEnum;

final class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('tenancy::tenants.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tenancy::tenants.plural');
    }

    /**
     * Filament title-cases the plural model label by default, which turns
     * Russian menu copy into "Тенанты И Субдомены". The menu uses sentence case.
     */
    public static function getNavigationLabel(): string
    {
        return __('tenancy::tenants.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('tenancy::tenants.sections.identity'))
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        TextInput::make('name')
                            ->label(__('tenancy::tenants.fields.name'))
                            ->required()->maxLength(150)->rule('string')
                            ->columnSpanFull(),
                        TextInput::make('subdomain')
                            ->label(__('tenancy::tenants.fields.subdomain'))
                            ->required()->maxLength(63)
                            ->helperText(__('tenancy::tenants.hints.subdomain'))
                            ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : Tenant::normalizeSubdomain($state))
                            ->rules(fn (?Tenant $record): array => [
                                new ValidSubdomain,
                                new CaseInsensitiveUnique(Tenant::class, 'subdomain', $record?->getKey()),
                            ]),
                        TextInput::make('domain')
                            ->label(__('tenancy::tenants.fields.domain'))
                            ->maxLength(253)
                            ->helperText(__('tenancy::tenants.hints.domain'))
                            ->formatStateUsing(fn (?string $state): ?string => $state === null || trim($state) === '' ? null : Tenant::normalizeDomain($state))
                            ->rules(fn (?Tenant $record): array => [
                                new ValidDomain,
                                new CaseInsensitiveUnique(Tenant::class, 'domain', $record?->getKey(), normalizer: Tenant::normalizeDomain(...)),
                            ]),
                    ]),
                ]),
            Section::make(__('tenancy::tenants.sections.contact'))
                ->schema([
                    TextInput::make('contact_email')
                        ->label(__('tenancy::tenants.fields.contact_email'))
                        ->email()->maxLength(255),
                    Toggle::make('is_active')
                        ->label(__('tenancy::tenants.fields.is_active'))
                        ->default(true),
                    Textarea::make('notes')
                        ->label(__('tenancy::tenants.fields.notes'))
                        ->rows(3)->maxLength(5000)->columnSpanFull(),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('distributors'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('tenancy::tenants.fields.name'))->searchable()->sortable(),
                TextColumn::make('subdomain')->label(__('tenancy::tenants.fields.subdomain'))->badge()->searchable()->sortable()->copyable(),
                TextColumn::make('domain')->label(__('tenancy::tenants.fields.domain'))->searchable()->sortable()->placeholder('—')->copyable(),
                TextColumn::make('contact_email')->label(__('tenancy::tenants.fields.contact_email'))->searchable()->placeholder('—'),
                IconColumn::make('is_active')->label(__('tenancy::tenants.fields.is_active'))->boolean()->alignCenter(),
                TextColumn::make('distributors_count')->label(__('tenancy::tenants.fields.distributors'))->badge()->color('gray')->alignCenter(),
                TextColumn::make('created_at')->label(__('tenancy::tenants.fields.created_at'))->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedGlobeAlt)
            ->emptyStateHeading(__('tenancy::tenants.empty.heading'))
            ->emptyStateDescription(__('tenancy::tenants.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageTenants::route('/')];
    }
}
