<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\AttributeSets;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeSet;
use Modules\Catalog\Filament\Resources\AttributeSets\Pages\ManageAttributeSets;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Core\Filament\Components\TranslatableTabs;

final class AttributeSetResource extends Resource
{
    protected static ?string $model = AttributeSet::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::RectangleStack;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('catalog::ui.groups.characteristics');
    }

    public static function getModelLabel(): string
    {
        return __('catalog::attributes.set_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog::attributes.set_plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof AttributeSet ? CatalogLookups::translated($record, 'name') : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * @return list<Component>
     */
    public static function formComponents(): array
    {
        return [
            TranslatableTabs::make('content')
                ->tracked(['name'])
                ->fields(fn (string $locale, bool $isDefault): array => [
                    TextInput::make("name.{$locale}")->label(__('catalog::attributes.fields.name'))->required($isDefault)->maxLength(150),
                ]),
            TextInput::make('code')
                ->label(__('catalog::attributes.fields.code'))
                ->required()
                ->maxLength(64)
                ->alphaDash()
                ->unique('catalog_attribute_sets', 'code', ignoreRecord: true)
                ->disabledOn('edit'),
            Repeater::make('set_attributes')
                ->label(__('catalog::attributes.set_attributes.title'))
                ->addActionLabel(__('catalog::attributes.set_attributes.add'))
                ->reorderableWithButtons()
                ->defaultItems(0)
                ->itemLabel(fn (array $state): ?string => filled($state['attribute_id'] ?? null) ? (self::attributeOptions()[$state['attribute_id']] ?? null) : null)
                ->table([
                    TableColumn::make(__('catalog::attributes.set_attributes.attribute')),
                    TableColumn::make(__('catalog::attributes.set_attributes.group'))->width('12rem'),
                    TableColumn::make(__('catalog::attributes.set_attributes.required'))->width('7rem')->alignCenter(),
                ])
                ->schema([
                    Select::make('attribute_id')
                        ->options(fn (): array => self::attributeOptions())
                        ->searchable()
                        ->required()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('group_code')->default('general')->required()->maxLength(64)->datalist(fn (): array => self::groupCodes()),
                    Toggle::make('is_required')->inline(false),
                ]),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function attributeOptions(): array
    {
        return Attribute::query()->orderBy('sort')->get(['id', 'name', 'code'])
            ->mapWithKeys(fn (Attribute $a): array => [$a->id => CatalogLookups::translated($a, 'name').' · '.$a->code])
            ->all();
    }

    /**
     * @return list<string>
     */
    private static function groupCodes(): array
    {
        return DB::table('catalog_attribute_set_attributes')->distinct()->orderBy('group_code')->pluck('group_code')->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function fillData(AttributeSet $set): array
    {
        return [
            ...$set->attributesToArray(),
            'set_attributes' => DB::table('catalog_attribute_set_attributes')
                ->where('attribute_set_id', $set->id)
                ->orderBy('sort')
                ->get()
                ->map(fn (object $row): array => [
                    'attribute_id' => (int) $row->attribute_id,
                    'group_code' => (string) $row->group_code,
                    'is_required' => (bool) $row->is_required,
                ])
                ->all(),
        ];
    }

    /**
     * Saves the set and replaces its attribute links (row order becomes the sort order).
     *
     * @param  array<string, mixed>  $data
     */
    public static function persist(?AttributeSet $set, array $data): AttributeSet
    {
        return DB::transaction(function () use ($set, $data): AttributeSet {
            $rows = array_values((array) ($data['set_attributes'] ?? []));
            unset($data['set_attributes']);
            $data['name'] = CatalogLookups::filterTranslations((array) ($data['name'] ?? []));

            $set ??= new AttributeSet;
            $set->fill($data)->save();

            $sync = [];
            foreach ($rows as $position => $row) {
                $sync[(int) $row['attribute_id']] = [
                    'group_code' => (string) ($row['group_code'] ?: 'general'),
                    'is_required' => (bool) ($row['is_required'] ?? false),
                    'sort' => $position,
                ];
            }
            $set->attributes()->sync($sync);

            return $set;
        });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('attributes'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog::attributes.fields.name'))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw('name::text ilike ?', [CatalogLookups::contains($search)])
                        ->orWhere('code', 'ilike', CatalogLookups::contains($search)))),
                TextColumn::make('code')->label(__('catalog::attributes.fields.code'))->fontFamily(FontFamily::Mono)->copyable()->color('gray'),
                TextColumn::make('attributes_count')->label(__('catalog::attributes.fields.attributes_count'))->badge()->color('gray')->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('4xl')
                    ->mutateRecordDataUsing(fn (array $data, AttributeSet $record): array => self::fillData($record))
                    ->using(fn (AttributeSet $record, array $data): Model => self::persist($record, $data)),
                DeleteAction::make()->modalDescription(__('catalog::attributes.set_delete_description')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedRectangleStack)
            ->emptyStateHeading(__('catalog::attributes.set_empty.heading'))
            ->emptyStateDescription(__('catalog::attributes.set_empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageAttributeSets::route('/')];
    }
}
