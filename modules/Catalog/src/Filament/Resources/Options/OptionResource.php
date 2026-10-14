<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Options;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Filament\Resources\Options\Pages\CreateOption;
use Modules\Catalog\Filament\Resources\Options\Pages\EditOption;
use Modules\Catalog\Filament\Resources\Options\Pages\ListOptions;
use Modules\Catalog\Filament\Resources\Options\Schemas\OptionForm;
use Modules\Catalog\Filament\Resources\Options\Tables\OptionsTable;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Clusters\CatalogCluster;

final class OptionResource extends Resource
{
    protected static ?string $model = Option::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::AdjustmentsHorizontal;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('catalog::options_ui.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog::options_ui.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Option ? CatalogLookups::translated($record, 'name') : null;
    }

    public static function form(Schema $schema): Schema
    {
        return OptionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OptionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOptions::route('/'),
            'create' => CreateOption::route('/create'),
            'edit' => EditOption::route('/{record}/edit'),
        ];
    }
}
