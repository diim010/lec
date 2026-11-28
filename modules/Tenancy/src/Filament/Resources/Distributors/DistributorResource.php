<?php

declare(strict_types=1);

namespace Modules\Tenancy\Filament\Resources\Distributors;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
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
use Modules\Tenancy\Domain\Models\Distributor;
use Modules\Tenancy\Domain\Rules\CaseInsensitiveUnique;
use Modules\Tenancy\Domain\Rules\ValidDistributorCode;
use Modules\Tenancy\Filament\Resources\Distributors\Pages\ManageDistributors;
use UnitEnum;

final class DistributorResource extends Resource
{
    protected static ?string $model = Distributor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('tenancy::distributors.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tenancy::distributors.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('tenancy::distributors.sections.identity'))
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        TextInput::make('name')
                            ->label(__('tenancy::distributors.fields.name'))
                            ->required()->maxLength(150)
                            ->columnSpanFull(),
                        TextInput::make('code')
                            ->label(__('tenancy::distributors.fields.code'))
                            ->required()->maxLength(64)
                            ->helperText(__('tenancy::distributors.hints.code'))
                            ->rules(fn (?Distributor $record): array => [
                                new ValidDistributorCode,
                                new CaseInsensitiveUnique(Distributor::class, 'code', $record?->getKey()),
                            ]),
                        Select::make('tenant_id')
                            ->label(__('tenancy::distributors.fields.tenant'))
                            ->relationship('tenant', 'name')
                            ->searchable()->preload()->nullable()
                            ->helperText(__('tenancy::distributors.hints.tenant')),
                    ]),
                ]),
            Section::make(__('tenancy::distributors.sections.contact'))
                ->schema([
                    TextInput::make('contact_email')
                        ->label(__('tenancy::distributors.fields.contact_email'))
                        ->email()->maxLength(255),
                    TextInput::make('contact_phone')
                        ->label(__('tenancy::distributors.fields.contact_phone'))
                        ->type('tel')->maxLength(32),
                    Toggle::make('is_active')
                        ->label(__('tenancy::distributors.fields.is_active'))
                        ->default(true),
                    Textarea::make('notes')
                        ->label(__('tenancy::distributors.fields.notes'))
                        ->rows(3)->maxLength(5000)->columnSpanFull(),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tenant'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('tenancy::distributors.fields.name'))->searchable()->sortable(),
                TextColumn::make('code')->label(__('tenancy::distributors.fields.code'))->badge()->searchable()->sortable()->copyable(),
                TextColumn::make('tenant.name')->label(__('tenancy::distributors.fields.tenant'))->searchable()->placeholder('—'),
                TextColumn::make('contact_email')->label(__('tenancy::distributors.fields.contact_email'))->searchable()->placeholder('—'),
                TextColumn::make('contact_phone')->label(__('tenancy::distributors.fields.contact_phone'))->placeholder('—'),
                IconColumn::make('is_active')->label(__('tenancy::distributors.fields.is_active'))->boolean()->alignCenter(),
                TextColumn::make('created_at')->label(__('tenancy::distributors.fields.created_at'))->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedBuildingStorefront)
            ->emptyStateHeading(__('tenancy::distributors.empty.heading'))
            ->emptyStateDescription(__('tenancy::distributors.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageDistributors::route('/')];
    }
}
