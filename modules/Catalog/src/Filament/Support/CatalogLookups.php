<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Tax\Domain\Contracts\TaxClassDirectory;

/**
 * Select options and small helpers shared by the Catalog admin screens. No caching on purpose:
 * every call is one cheap query, and a static cache would leak between requests and tests.
 */
final class CatalogLookups
{
    public const BREADCRUMB_SEPARATOR = ' › ';

    /**
     * Category id => breadcrumb label ("Одежда › Мужское › Футболки"), sorted by label.
     *
     * @return array<int, string>
     */
    public static function categoryOptions(): array
    {
        $categories = Category::query()->get(['id', 'name', 'path']);
        $names = $categories->mapWithKeys(fn (Category $c): array => [$c->id => self::translated($c, 'name')]);

        $options = [];
        foreach ($categories as $category) {
            $options[$category->id] = collect($category->pathIds())
                ->map(fn (int $id): string => (string) ($names[$id] ?? $id))
                ->implode(self::BREADCRUMB_SEPARATOR);
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function brandOptions(): array
    {
        return Brand::query()->get(['id', 'name'])
            ->mapWithKeys(fn (Brand $b): array => [$b->id => self::translated($b, 'name')])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->all();
    }

    /**
     * Option library entries: id => "Цвет · color".
     *
     * @return array<int, string>
     */
    public static function optionLibrary(): array
    {
        return Option::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'code'])
            ->mapWithKeys(fn (Option $o): array => [$o->id => self::translated($o, 'name').' · '.$o->code])
            ->all();
    }

    /**
     * Library option with its values, memoised for the current request (a form render asks for the
     * same option many times).
     */
    public static function option(int|string|null $id): ?Option
    {
        if (blank($id)) {
            return null;
        }

        $key = 'catalog.ui.option.'.(int) $id;

        if (! app()->bound($key)) {
            app()->instance($key, Option::query()->with('values')->find((int) $id) ?? false);
        }

        $option = app($key);

        return $option instanceof Option ? $option : null;
    }

    /**
     * Allowed value choices of a library option: value id => label.
     *
     * @return array<int, string>
     */
    public static function optionValueChoices(int|string|null $optionId): array
    {
        return self::option($optionId)?->values
            ->where('is_active', true)
            ->mapWithKeys(fn (OptionValue $v): array => [$v->id => self::translated($v, 'label')])
            ->all() ?? [];
    }

    /**
     * Tax classes for the product form; null when the Tax module is not available.
     *
     * @return array<int, string>|null
     */
    public static function taxClassOptions(): ?array
    {
        return self::taxModuleAvailable() ? app(TaxClassDirectory::class)->options() : null;
    }

    public static function taxModuleAvailable(): bool
    {
        return app()->bound(TaxClassDirectory::class);
    }

    /**
     * Active content locales, default first.
     *
     * @return list<string>
     */
    public static function locales(): array
    {
        return app(LocaleProvider::class)->active();
    }

    public static function defaultLocale(): string
    {
        return app(LocaleProvider::class)->default();
    }

    public static function baseCurrency(): string
    {
        return app(CurrencyProvider::class)->base();
    }

    /**
     * Translated attribute for the UI locale, falling back to any available language.
     */
    public static function translated(Model $model, string $attribute): string
    {
        $translations = method_exists($model, 'getTranslations') ? $model->getTranslations($attribute) : [];

        if ($translations === []) {
            return '';
        }

        return (string) ($translations[app()->getLocale()] ?? $translations[self::defaultLocale()] ?? reset($translations));
    }

    /**
     * Plain value => label options of a backed enum. Used for multi-select filters: Filament's
     * indicator code cannot handle the enum state cast of `->options(Enum::class)->multiple()`.
     *
     * @param  class-string<\BackedEnum&HasLabel>  $enum
     * @return array<string, string>
     */
    public static function enumOptions(string $enum): array
    {
        $options = [];
        foreach ($enum::cases() as $case) {
            $options[(string) $case->value] = (string) $case->getLabel();
        }

        return $options;
    }

    /**
     * Filament casts enum-backed field state to enum instances; this returns the plain backing value.
     */
    public static function scalar(mixed $state): mixed
    {
        return $state instanceof \BackedEnum ? $state->value : $state;
    }

    /**
     * LIKE pattern matching $term anywhere, with wildcards escaped.
     */
    public static function contains(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($term)).'%';
    }

    /**
     * Drops blank translations so an empty tab never shadows the fallback language.
     *
     * @param  array<string, mixed>|null  $translations
     * @return array<string, string>
     */
    public static function filterTranslations(?array $translations): array
    {
        return array_filter($translations ?? [], fn (mixed $v): bool => is_string($v) && trim($v) !== '');
    }

    /**
     * Fills missing per-locale slugs from the name (transliteration-free: the locale's own slug).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withSlugs(array $data): array
    {
        $slugs = self::filterTranslations((array) ($data['slug'] ?? []));

        foreach (self::filterTranslations((array) ($data['name'] ?? [])) as $locale => $name) {
            if (! isset($slugs[$locale])) {
                $slugs[$locale] = Str::slug($name, language: $locale) ?: Str::slug($name);
            }
        }

        $data['slug'] = array_filter($slugs, fn (string $slug): bool => $slug !== '');

        return $data;
    }
}
