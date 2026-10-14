<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Categories;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Filament\Resources\Categories\Pages\ManageCategories;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Catalog\Filament\Support\CategoryTree;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Core\Filament\Components\TranslatableTabs;

/**
 * The category tree as one indented table: sibling order by position, "move" re-parents a branch
 * (the model re-paths the subtree), up/down reorders among siblings.
 */
final class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolderOpen;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::FolderOpen;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getModelLabel(): string
    {
        return __('catalog::categories_ui.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog::categories_ui.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Category ? CatalogLookups::translated($record, 'name') : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * @return list<Component>
     */
    public static function formComponents(bool $excludeRecordFromParents = true): array
    {
        return [
            TranslatableTabs::make('content')
                ->tracked(['name'])
                ->fields(fn (string $locale, bool $isDefault): array => [
                    TextInput::make("name.{$locale}")->label(__('catalog::categories_ui.fields.name'))->required($isDefault)->maxLength(150),
                    TextInput::make("slug.{$locale}")->label(__('catalog::categories_ui.fields.slug'))->maxLength(255)->helperText($isDefault ? __('catalog::categories_ui.hints.slug') : null),
                    Textarea::make("description.{$locale}")->label(__('catalog::categories_ui.fields.description'))->rows(2),
                ]),
            Select::make('parent_id')
                ->label(__('catalog::categories_ui.fields.parent'))
                ->options(fn (?Category $record): array => CategoryTree::parentOptions($excludeRecordFromParents ? $record : null))
                ->searchable()
                ->placeholder(__('catalog::categories_ui.root')),
            Toggle::make('is_active')->label(__('catalog::categories_ui.fields.is_active'))->default(true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function cleanData(array $data): array
    {
        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = CatalogLookups::filterTranslations((array) $data[$field]);
            }
        }

        $data['parent_id'] = blank($data['parent_id'] ?? null) ? null : (int) $data['parent_id'];

        return CatalogLookups::withSlugs($data);
    }

    /**
     * Creates a category at the end of its parent's children.
     *
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data): Category
    {
        $data = self::cleanData($data);
        $data['position'] = 1 + (int) Category::query()->where('parent_id', $data['parent_id'])->max('position');

        return Category::query()->create($data);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount(['products', 'children'])
                ->orderByRaw(CategoryTree::ORDER_SQL))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog::categories_ui.fields.name'))
                    ->html()
                    ->formatStateUsing(fn (Category $record): HtmlString => new HtmlString(
                        '<span style="display:inline-flex;align-items:center;gap:.4rem;padding-inline-start:'.($record->depth * 1.5).'rem">'
                        .($record->depth > 0 ? '<span style="opacity:.4">└</span>' : '')
                        .'<span style="font-weight:'.($record->depth === 0 ? '600' : '400').'">'.e(CatalogLookups::translated($record, 'name')).'</span></span>',
                    ))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw('name::text ilike ?', [CatalogLookups::contains($search)])),
                TextColumn::make('children_count')->label(__('catalog::categories_ui.fields.children'))->badge()->color('gray')->alignCenter()->visibleFrom('md'),
                TextColumn::make('products_count')->label(__('catalog::categories_ui.fields.products'))->badge()->color('gray')->alignCenter(),
                ToggleColumn::make('is_active')
                    ->label(__('catalog::categories_ui.fields.is_active'))
                    ->disabled(fn (Category $record): bool => ! Gate::allows('update', $record)),
            ])
            ->filters([TernaryFilter::make('is_active')->label(__('catalog::categories_ui.fields.is_active'))])
            ->recordActions([
                Action::make('moveUp')
                    ->hiddenLabel()
                    ->tooltip(__('catalog::categories_ui.actions.move_up'))
                    ->icon(Heroicon::OutlinedArrowUp)
                    ->color('gray')
                    ->iconButton()
                    ->authorize(fn (Category $record): bool => Gate::allows('update', $record))
                    ->visible(fn (Category $record): bool => CategoryTree::canMove($record, -1))
                    ->action(fn (Category $record) => CategoryTree::move($record, -1)),
                Action::make('moveDown')
                    ->hiddenLabel()
                    ->tooltip(__('catalog::categories_ui.actions.move_down'))
                    ->icon(Heroicon::OutlinedArrowDown)
                    ->color('gray')
                    ->iconButton()
                    ->authorize(fn (Category $record): bool => Gate::allows('update', $record))
                    ->visible(fn (Category $record): bool => CategoryTree::canMove($record, 1))
                    ->action(fn (Category $record) => CategoryTree::move($record, 1)),
                ActionGroup::make([
                    EditAction::make()->modalWidth('2xl')->mutateDataUsing(fn (array $data): array => self::cleanData($data)),
                    Action::make('addChild')
                        ->label(__('catalog::categories_ui.actions.add_child'))
                        ->icon(Heroicon::OutlinedPlusCircle)
                        ->authorize(fn (): bool => Gate::allows('create', Category::class))
                        ->modalWidth('2xl')
                        ->fillForm(fn (Category $record): array => ['parent_id' => $record->id, 'is_active' => true])
                        ->schema(fn (): array => self::formComponents(excludeRecordFromParents: false))
                        ->action(function (array $data): void {
                            self::create($data);
                            Notification::make()->success()->title(__('catalog::categories_ui.notifications.created'))->send();
                        }),
                    Action::make('move')
                        ->label(__('catalog::categories_ui.actions.move'))
                        ->icon(Heroicon::OutlinedArrowsUpDown)
                        ->authorize(fn (Category $record): bool => Gate::allows('update', $record))
                        ->modalWidth('lg')
                        ->modalHeading(fn (Category $record): string => __('catalog::categories_ui.actions.move_heading', ['name' => CatalogLookups::translated($record, 'name')]))
                        ->fillForm(fn (Category $record): array => ['parent_id' => $record->parent_id])
                        ->schema([
                            Select::make('parent_id')
                                ->label(__('catalog::categories_ui.fields.parent'))
                                ->options(fn (Category $record): array => CategoryTree::parentOptions($record))
                                ->searchable()
                                ->placeholder(__('catalog::categories_ui.root')),
                        ])
                        ->action(function (Category $record, array $data): void {
                            try {
                                $record->update(['parent_id' => blank($data['parent_id'] ?? null) ? null : (int) $data['parent_id']]);
                            } catch (DomainRuleViolation $violation) {
                                Notification::make()->danger()->title($violation->getMessage())->send();

                                return;
                            }

                            Notification::make()->success()->title(__('catalog::categories_ui.notifications.moved'))->send();
                        }),
                    DeleteAction::make()
                        ->disabled(fn (Category $record): bool => $record->children_count > 0)
                        ->tooltip(fn (Category $record): ?string => $record->children_count > 0 ? __('catalog::categories_ui.delete_blocked', ['count' => $record->children_count]) : null)
                        ->modalDescription(fn (Category $record): string => __('catalog::categories_ui.delete_description', ['count' => $record->products_count])),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedFolderOpen)
            ->emptyStateHeading(__('catalog::categories_ui.empty.heading'))
            ->emptyStateDescription(__('catalog::categories_ui.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
