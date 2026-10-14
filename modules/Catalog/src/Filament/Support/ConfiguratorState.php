<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\ResolvedConfiguration;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Infrastructure\ProductOptionLoader;
use Modules\Core\Domain\Context\CommerceContext;

/**
 * Runs the real ConfigurationResolver for the configurator preview. Hidden options (shows_if) drop
 * their stale selections so the preview never reports errors for fields the user cannot see.
 * Results are memoised per request: one render asks for the same resolution several times.
 */
final class ConfiguratorState
{
    /**
     * @return list<OptionDefinition>
     */
    public static function definitions(Product $product): array
    {
        return app(ProductOptionLoader::class)->options(self::fresh($product));
    }

    /**
     * @param  array<string, mixed>  $selections  option code → value code(s) / raw entry
     */
    public static function resolve(Product $product, array $selections, string $currency, string $quantity = '1'): ResolvedConfiguration
    {
        $selections = self::normalise($selections);
        $key = 'catalog.ui.configurator.'.md5($product->id.'|'.$currency.'|'.$quantity.'|'.json_encode($selections));

        if (app()->bound($key)) {
            return app($key);
        }

        $resolved = self::run($product, $selections, $currency, $quantity);

        $hidden = array_keys(array_filter($resolved->optionStates, fn ($state): bool => ! $state->visible));
        $stale = array_intersect_key($selections, array_flip($hidden));
        if ($stale !== []) {
            $resolved = self::run($product, array_diff_key($selections, $stale), $currency, $quantity);
        }

        app()->instance($key, $resolved);

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $selections
     * @return array<string, mixed>
     */
    private static function normalise(array $selections): array
    {
        return array_filter($selections, fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * @param  array<string, mixed>  $selections
     */
    private static function run(Product $product, array $selections, string $currency, string $quantity): ResolvedConfiguration
    {
        $input = ConfigurationInput::fromArray(['selections' => $selections, 'quantity' => $quantity === '' ? '1' : $quantity]);

        return app(ConfigurationResolver::class)->resolve(
            $product->id,
            $input,
            new CommerceContext(locale: app()->getLocale(), currency: $currency),
        );
    }

    private static function fresh(Product $product): Product
    {
        return Product::query()->findOrFail($product->id);
    }
}
