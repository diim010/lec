<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\Warehouses\Schemas;

use DateTimeZone;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Filament\Support\StockLookups;
use Modules\Inventory\Infrastructure\UniqueWarehouseCode;

/**
 * Layout (docs/ux/admin-ia.md §3.6): main column with identity and address, side column with status and
 * channel assignment. The address uses the Core Address value object's fields.
 */
final class WarehouseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Grid::make(1)->columnSpan(['lg' => 2])->schema([
                    Section::make(__('inventory::warehouses.sections.main'))->schema([
                        TranslatableTabs::make('content')
                            ->tracked(['name'])
                            ->fields(fn (string $locale, bool $isDefault): array => [
                                TextInput::make("name.{$locale}")->label(__('inventory::warehouses.fields.name'))->required($isDefault)->maxLength(150),
                            ]),
                        Grid::make(['default' => 1, 'sm' => 2])->schema([
                            TextInput::make('code')
                                ->label(__('inventory::warehouses.fields.code'))
                                ->required()
                                ->maxLength(64)
                                ->regex('/^[A-Za-z0-9_-]+$/')
                                ->rules([fn (?Warehouse $record): UniqueWarehouseCode => new UniqueWarehouseCode($record)])
                                ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                                ->helperText(__('inventory::warehouses.hints.code')),
                            Select::make('timezone')
                                ->label(__('inventory::warehouses.fields.timezone'))
                                ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                                ->searchable()
                                ->default('UTC')
                                ->required()
                                ->helperText(__('inventory::warehouses.hints.timezone')),
                        ]),
                    ]),
                    Section::make(__('inventory::warehouses.sections.address'))->description(__('inventory::warehouses.hints.address'))->schema([
                        Grid::make(['default' => 1, 'sm' => 2])->schema([
                            Select::make('country_code')
                                ->label(__('inventory::warehouses.fields.country'))
                                ->options(fn (): array => StockLookups::countries())
                                ->searchable()
                                ->required()
                                ->exists('loc_countries', 'code'),
                            TextInput::make('address.region_code')->label(__('inventory::warehouses.fields.region'))->maxLength(10),
                            TextInput::make('address.city')->label(__('inventory::warehouses.fields.city'))->maxLength(128),
                            TextInput::make('address.postcode')->label(__('inventory::warehouses.fields.postcode'))->maxLength(16),
                            TextInput::make('address.line1')->label(__('inventory::warehouses.fields.line1'))->maxLength(255)->columnSpanFull(),
                            TextInput::make('address.line2')->label(__('inventory::warehouses.fields.line2'))->maxLength(255)->columnSpanFull(),
                            TextInput::make('address.phone')->label(__('inventory::warehouses.fields.phone'))->tel()->maxLength(32),
                        ]),
                    ]),
                ]),
                Grid::make(1)->columnSpan(['lg' => 1])->schema([
                    Section::make(__('inventory::warehouses.sections.status'))->schema([
                        Toggle::make('is_active')->label(__('inventory::warehouses.fields.is_active'))->default(true)->helperText(__('inventory::warehouses.hints.is_active')),
                        Toggle::make('is_default')->label(__('inventory::warehouses.fields.is_default'))->default(false)->helperText(__('inventory::warehouses.hints.is_default')),
                        TextInput::make('priority')
                            ->label(__('inventory::warehouses.fields.priority'))
                            ->numeric()->integer()->minValue(0)->maxValue(32767)->default(100)->required()
                            ->helperText(__('inventory::warehouses.hints.priority')),
                    ]),
                    Section::make(__('inventory::warehouses.sections.channels'))->description(__('inventory::warehouses.hints.channels'))->schema([
                        Repeater::make('channels')
                            ->label(__('inventory::warehouses.fields.channels'))
                            ->hiddenLabel()
                            ->schema([
                                Select::make('channel_id')
                                    ->label(__('inventory::warehouses.fields.channel'))
                                    ->options(fn (): array => StockLookups::channels())
                                    ->required()
                                    ->distinct()
                                    ->exists('loc_channels', 'id'),
                                TextInput::make('priority')
                                    ->label(__('inventory::warehouses.fields.channel_priority'))
                                    ->numeric()->integer()->minValue(0)->maxValue(32767)->default(100)->required(),
                            ])
                            ->columns(2)
                            ->maxItems(100)
                            ->defaultItems(0)
                            ->addActionLabel(__('inventory::warehouses.actions.add_channel'))
                            ->itemLabel(fn (array $state): ?string => isset($state['channel_id']) ? (StockLookups::channels()[(int) $state['channel_id']] ?? null) : null),
                    ]),
                ]),
            ]),
        ]);
    }
}
