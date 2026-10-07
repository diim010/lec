<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Components;

use Closure;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Modules\Core\Domain\Contracts\LocaleProvider;

/**
 * One tab per content locale (default first) for spatie/laravel-translatable fields.
 * Paths "name.<locale>" map to the JSONB translations. Tabs of non-default locales
 * with untranslated required fields get a warning badge.
 *
 *   TranslatableTabs::make('content')->fields(fn (string $locale, bool $isDefault) => [
 *       TextInput::make("name.{$locale}")->required($isDefault),
 *   ])->tracked(['name'])
 */
class TranslatableTabs extends Tabs
{
    protected ?Closure $fieldsUsing = null;

    /** @var list<string> */
    protected array $tracked = [];

    public function fields(Closure $fields): static
    {
        $this->fieldsUsing = $fields;
        $this->persistTabInQueryString('lang');
        $this->tabs(fn (): array => $this->buildTabs());

        return $this;
    }

    /**
     * Attributes whose missing translation flags a tab.
     *
     * @param  list<string>  $attributes
     */
    public function tracked(array $attributes): static
    {
        $this->tracked = $attributes;

        return $this;
    }

    /**
     * @return list<Tab>
     */
    protected function buildTabs(): array
    {
        $locales = app(LocaleProvider::class);
        $default = $locales->default();

        return array_map(function (string $locale) use ($default, $locales): Tab {
            $isDefault = $locale === $default;
            $tab = Tab::make(strtoupper($locale))
                ->key('lang-'.$locale)
                ->schema(($this->fieldsUsing)($locale, $isDefault));

            if (! $isDefault && $this->tracked !== []) {
                $tab->badge(fn (Get $get): ?string => collect($this->tracked)
                    ->contains(fn (string $attr): bool => filled($get("{$attr}.{$default}")) && blank($get("{$attr}.{$locale}"))) ? '!' : null)
                    ->badgeColor('warning');
            }

            if ($locales->isRtl($locale)) {
                $tab->extraAttributes(['dir' => 'rtl']);
            }

            return $tab;
        }, $locales->active());
    }
}
