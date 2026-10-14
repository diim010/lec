<?php

declare(strict_types=1);

namespace Modules\Catalog\Tests\Support;

use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\OptionValueDefinition;
use Modules\Catalog\Application\Data\RuleDefinition;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductOption;

/**
 * Builders for option definitions (pure) and for persisted products with options (DB).
 */
final class OptionFixtures
{
    private static int $ids = 0;

    /**
     * @param  list<string>  $codes
     */
    public static function option(string $code, OptionType $type, array $codes = [], bool $required = true, bool $variant = true, array $config = []): OptionDefinition
    {
        $values = array_map(fn (string $c): OptionValueDefinition => new OptionValueDefinition(
            id: ++self::$ids, code: $c, label: ['en' => ucfirst($c), 'ru' => ucfirst($c).'-ru'], swatch: null,
            priceType: PriceModifierType::None, pricePercent: null, priceAmounts: [], weightGrams: 0, skuSuffix: null, isDefault: false,
        ), $codes);

        return new OptionDefinition(++self::$ids, $code, ['en' => ucfirst($code)], $type, $required, $variant && $type->hasValues(), $config, $values);
    }

    /**
     * @return list<OptionDefinition>
     */
    public static function apparel(): array
    {
        return [
            self::option('color', OptionType::Swatch, ['red', 'blue', 'green']),
            self::option('size', OptionType::Select, ['s', 'm', 'l']),
            self::option('material', OptionType::Radio, ['cotton', 'metal'], required: false, variant: false),
            self::option('engraving', OptionType::Text, required: false, variant: false, config: ['max_length' => 10]),
        ];
    }

    /**
     * @param  array<string, mixed>  $condition
     * @param  list<string>|null  $values
     * @param  array<string, string>  $message
     */
    public static function rule(OptionRuleType $type, array $condition, string $option, ?array $values = null, array $message = [], int $priority = 0): RuleDefinition
    {
        return new RuleDefinition(++self::$ids, $type, $condition, $option, $values, $message, $priority);
    }

    /**
     * Persists a configurable product with the given library options attached.
     *
     * @param  array<string, array{type?: OptionType, values?: array<string, array<string, mixed>|string>, required?: bool, variant?: bool, config?: array<string, mixed>}>  $options
     */
    public static function product(array $options, string $sku = 'TSHIRT'): Product
    {
        $product = Product::factory()->configurable()->create(['sku' => $sku]);

        foreach (array_values($options) as $position => $spec) {
            $code = array_keys($options)[$position];
            $option = Option::factory()
                ->ofType($spec['type'] ?? OptionType::Select, $spec['config'] ?? [])
                ->withValues($spec['values'] ?? [])
                ->create(['code' => $code, 'name' => ['en' => ucfirst($code), 'ru' => ucfirst($code)]]);

            ProductOption::create([
                'product_id' => $product->id,
                'option_id' => $option->id,
                'is_required' => $spec['required'] ?? true,
                'affects_variant' => $spec['variant'] ?? true,
                'position' => $position,
            ]);
        }

        return $product->refresh();
    }

    public static function value(string $optionCode, string $valueCode): OptionValue
    {
        return OptionValue::query()->whereHas('option', fn ($q) => $q->where('code', $optionCode))->where('code', $valueCode)->firstOrFail();
    }

    public static function configurableType(): ProductType
    {
        return ProductType::Configurable;
    }
}
