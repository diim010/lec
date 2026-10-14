<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\Schemas;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Extensions\ProductFormExtensions;
use Modules\Catalog\Filament\Resources\Brands\BrandResource;
use Modules\Catalog\Filament\Support\AttributeFields;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Core\Filament\Components\TranslatableTabs;

/**
 * Layout plan (docs/ux/admin-ia.md §5.1)
 *
 *  Create (short):  type · name (locale tabs) · SKU / brand · categories      → redirects to edit
 *  Edit:            Grid 3
 *                   ├─ span 2: Tabs [Main | Options* | …extensions (Pricing, Inventory) | SEO]
 *                   └─ span 1: Section "Publication" (status, categories, visibility, publish date)
 *                              Section "Summary" (variants, last update)
 *                   * configurable / bundle products only
 */
final class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Tabs::make('product')
                    ->persistTabInQueryString('tab')
                    ->columnSpan(['lg' => 2])
                    ->tabs(fn (string $operation): array => $operation === 'create'
                        ? [self::createTab()]
                        : [self::mainTab(), ProductOptionsTab::make(), ...ProductFormExtensions::tabs(), self::seoTab()]),
                self::sidebar(),
            ]),
        ]);
    }

    private static function createTab(): Tab
    {
        return Tab::make(__('catalog::products_ui.tabs.main'))->icon(Heroicon::OutlinedPencilSquare)->schema([
            ToggleButtons::make('type')
                ->label(__('catalog::products_ui.fields.type'))
                ->options(ProductType::class)
                ->default(ProductType::Simple->value)
                ->inline()
                ->required()
                ->live()
                ->helperText(fn (Get $get): ?string => ProductType::tryFrom((string) CatalogLookups::scalar($get('type')))?->getDescription()),
            self::nameTabs(),
            Grid::make(['default' => 1, 'md' => 2])->schema([self::skuInput(), self::brandSelect()]),
            self::categorySelect(),
        ]);
    }

    private static function mainTab(): Tab
    {
        return Tab::make(__('catalog::products_ui.tabs.main'))->icon(Heroicon::OutlinedPencilSquare)->schema([
            self::nameTabs(),
            Grid::make(['default' => 1, 'md' => 2])->schema([
                self::skuInput(),
                self::brandSelect(),
                TextInput::make('weight_grams')->label(__('catalog::products_ui.fields.weight'))->numeric()->minValue(0)->integer()->suffix(__('catalog::ui.units.grams')),
                Select::make('tax_class_id')
                    ->label(__('catalog::products_ui.fields.tax_class'))
                    ->options(fn (): array => CatalogLookups::taxClassOptions() ?? [])
                    ->searchable()
                    ->placeholder(__('catalog::products_ui.fields.tax_class_default'))
                    ->visible(fn (): bool => CatalogLookups::taxModuleAvailable()),
            ]),
            Section::make(__('catalog::products_ui.sections.characteristics'))
                ->compact()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('attribute_set_id')
                        ->label(__('catalog::products_ui.fields.attribute_set'))
                        ->relationship('attributeSet', 'code')
                        ->getOptionLabelFromRecordUsing(fn ($record): string => CatalogLookups::translated($record, 'name'))
                        ->searchable()
                        ->preload()
                        ->live()
                        ->columnSpanFull(),
                    Group::make(fn (Get $get): array => AttributeFields::forSet($get('attribute_set_id')))
                        ->columns(['default' => 1, 'md' => 2])
                        ->columnSpanFull(),
                ]),
        ]);
    }

    private static function seoTab(): Tab
    {
        return Tab::make(__('catalog::products_ui.tabs.seo'))->icon(Heroicon::OutlinedMagnifyingGlass)->schema([
            TranslatableTabs::make('seo')
                ->columnSpanFull()
                ->fields(fn (string $locale, bool $isDefault): array => [
                    TextInput::make("meta.title.{$locale}")->label(__('catalog::products_ui.fields.meta_title'))->maxLength(70)->live(onBlur: true),
                    Textarea::make("meta.description.{$locale}")->label(__('catalog::products_ui.fields.meta_description'))->rows(3)->maxLength(200)->live(onBlur: true),
                    TextInput::make("slug.{$locale}")
                        ->label(__('catalog::products_ui.fields.slug'))
                        ->maxLength(255)
                        ->rules([self::uniqueSlugRule($locale)]),
                    Html::make(fn (Get $get): string => self::snippet($locale, $get)),
                ]),
        ]);
    }

    private static function sidebar(): Group
    {
        return Group::make([
            Section::make(__('catalog::products_ui.sections.publication'))
                ->compact()
                ->schema([
                    ToggleButtons::make('status')
                        ->label(__('catalog::products_ui.fields.status'))
                        ->options(ProductStatus::class)
                        ->inline()
                        ->grouped()
                        ->required()
                        ->visibleOn('edit'),
                    Select::make('type')
                        ->label(__('catalog::products_ui.fields.type'))
                        ->options(ProductType::class)
                        ->disabled()
                        ->dehydrated(false)
                        ->visibleOn('edit'),
                    self::categorySelect()->visibleOn('edit'),
                    Toggle::make('is_visible')->label(__('catalog::products_ui.fields.is_visible'))->default(true)->visibleOn('edit'),
                    DateTimePicker::make('published_at')->label(__('catalog::products_ui.fields.published_at'))->seconds(false)->visibleOn('edit'),
                ]),
            Section::make(__('catalog::products_ui.sections.summary'))
                ->compact()
                ->visibleOn('edit')
                ->schema([
                    Text::make(fn (?Product $record): string => $record === null ? '' : __('catalog::products_ui.summary.variants', [
                        'total' => $record->variants()->count(),
                        'active' => $record->variants()->where('is_active', true)->count(),
                    ])),
                    Text::make(fn (?Product $record): string => $record?->updated_at === null ? '' : __('catalog::products_ui.summary.updated', ['when' => $record->updated_at->diffForHumans()]))->color('gray'),
                ]),
        ])->columnSpan(['lg' => 1]);
    }

    private static function nameTabs(): TranslatableTabs
    {
        return TranslatableTabs::make('content')
            ->columnSpanFull()
            ->tracked(['name'])
            ->fields(fn (string $locale, bool $isDefault): array => [
                TextInput::make("name.{$locale}")->label(__('catalog::products_ui.fields.name'))->required($isDefault)->maxLength(255),
                Textarea::make("short_description.{$locale}")->label(__('catalog::products_ui.fields.short_description'))->rows(2)->maxLength(500),
                RichEditor::make("description.{$locale}")->label(__('catalog::products_ui.fields.description'))->visibleOn('edit'),
            ]);
    }

    private static function skuInput(): TextInput
    {
        return TextInput::make('sku')
            ->label(__('catalog::products_ui.fields.sku'))
            ->required()
            ->maxLength(64)
            ->alphaDash()
            ->rules([fn (?Product $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                $taken = Product::query()
                    ->whereRaw('upper(sku) = ?', [mb_strtoupper((string) $value)])
                    ->when($record !== null, fn ($q) => $q->whereKeyNot($record->getKey()))
                    ->exists();

                if ($taken) {
                    $fail(__('catalog::products_ui.errors.sku_taken'));
                }
            }]);
    }

    private static function brandSelect(): Select
    {
        return Select::make('brand_id')
            ->label(__('catalog::products_ui.fields.brand'))
            ->options(fn (): array => CatalogLookups::brandOptions())
            ->searchable()
            ->createOptionForm(BrandResource::formComponents())
            ->createOptionUsing(fn (array $data): int => Brand::query()->create(BrandResource::cleanData($data))->getKey())
            ->createOptionAction(fn (Action $action): Action => $action->visible(fn (): bool => Gate::allows('create', Brand::class)));
    }

    private static function categorySelect(): Select
    {
        return Select::make('category_ids')
            ->label(__('catalog::products_ui.fields.categories'))
            ->multiple()
            ->options(fn (): array => CatalogLookups::categoryOptions())
            ->searchable()
            ->helperText(__('catalog::products_ui.fields.categories_hint'));
    }

    private static function uniqueSlugRule(string $locale): Closure
    {
        return fn (?Product $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($locale, $record): void {
            if (blank($value)) {
                return;
            }

            $taken = Product::query()
                ->withTrashed()
                ->whereRaw('slug->>? = ?', [$locale, (string) $value])
                ->when($record !== null, fn ($q) => $q->whereKeyNot($record->getKey()))
                ->exists();

            if ($taken) {
                $fail(__('catalog::products_ui.errors.slug_taken'));
            }
        };
    }

    private static function snippet(string $locale, Get $get): string
    {
        $title = e((string) ($get("meta.title.{$locale}") ?: $get("name.{$locale}") ?: '—'));
        $slug = e((string) ($get("slug.{$locale}") ?: ''));
        $description = e((string) ($get("meta.description.{$locale}") ?: $get("short_description.{$locale}") ?: ''));

        return '<div style="border:1px solid rgba(128,128,128,.25);border-radius:.5rem;padding:.75rem 1rem;max-width:42rem">'
            .'<div style="font-size:.75rem;opacity:.7">'.e(config('app.url')).'/'.$slug.'</div>'
            .'<div style="font-size:1.05rem;color:#1a0dab;font-weight:500">'.$title.'</div>'
            .'<div style="font-size:.85rem;opacity:.8">'.$description.'</div></div>';
    }
}
