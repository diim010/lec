<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\OptionError;
use Modules\Catalog\Application\Data\OptionPriceModifier;
use Modules\Catalog\Application\Data\OptionValueDefinition;
use Modules\Catalog\Application\Data\ResolvedConfiguration;
use Modules\Catalog\Application\Data\SelectedOption;
use Modules\Catalog\Domain\Contracts\ConfigurationAvailability;
use Modules\Catalog\Domain\Contracts\ConfigurationPricer;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Domain\Services\OptionRuleEngine;
use Modules\Catalog\Domain\ValueObjects\CombinationHash;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Contracts\CurrencyConverter;

/**
 * The configurator back-end: validates a selection, resolves the variant, collects price
 * modifiers/weight and — when the optional modules are enabled — asks Pricing for the price and
 * Inventory for availability. Selection problems never throw; they come back in the result.
 */
final class DefaultConfigurationResolver implements ConfigurationResolver
{
    public function __construct(
        private readonly ProductOptionLoader $loader,
        private readonly OptionRuleEngine $engine,
        private readonly CurrencyConverter $converter,
        private readonly CurrencyProvider $currencies,
        private readonly ?ConfigurationPricer $pricer = null,
        private readonly ?ConfigurationAvailability $availability = null,
    ) {}

    public function resolve(int $productId, ConfigurationInput $input, CommerceContext $context): ResolvedConfiguration
    {
        $product = Product::query()->findOrFail($productId);
        $options = $this->loader->options($product);
        $outcome = $this->engine->evaluate($options, $this->loader->rules($product), $input->selections, $context->locale);

        $errors = $outcome->errors;
        if (! is_numeric($input->quantity) || bccomp($input->quantity, '0', 4) <= 0) {
            $errors[] = new OptionError('quantity', 'invalid_quantity', __('catalog::errors.invalid_quantity'));
        }

        [$selected, $modifiers, $weight, $valueIds, $modifierErrors] = $this->collect($options, $outcome->effectiveSelections, $context);
        array_push($errors, ...$modifierErrors);

        $variant = $this->findVariant($product, $options, $valueIds, $errors, $context->locale);
        $weight += (int) ($variant->weight_grams ?? $product->weight_grams ?? 0);

        $usable = $errors === [] && $variant !== null;
        $price = $usable && $this->pricer !== null
            ? $this->pricer->price($variant->id, $input->quantity, $modifiers, $context)
            : null;
        $availability = $usable && $this->availability !== null
            ? $this->availability->availability($variant->id, $input->quantity, $context)
            : null;

        return new ResolvedConfiguration(
            isValid: $usable,
            variantId: $variant?->id,
            variantPublicId: $variant?->public_id,
            sku: $variant?->sku,
            options: $selected,
            errors: $errors,
            optionStates: $outcome->states,
            priceModifiers: $modifiers,
            unitPrice: $price?->unit,
            compareAtPrice: $price?->compareAt,
            weightGrams: $weight,
            availability: $availability,
            configurationHash: $this->hash($product->id, $outcome->effectiveSelections),
        );
    }

    /**
     * @param  list<OptionDefinition>  $options
     * @param  array<string, mixed>  $selections
     * @return array{list<SelectedOption>, list<OptionPriceModifier>, int, array<string, int>, list<OptionError>}
     */
    private function collect(array $options, array $selections, CommerceContext $context): array
    {
        $selected = [];
        $modifiers = [];
        $weight = 0;
        $valueIds = [];
        $errors = [];

        foreach ($options as $option) {
            $entries = array_values(array_filter(array_map('strval', (array) ($selections[$option->code] ?? [])), fn (string $v): bool => $v !== ''));
            if ($entries === []) {
                continue;
            }

            if (! $option->type->hasValues()) {
                $selected[] = new SelectedOption($option->code, $option->nameFor($context->locale), $entries[0], $entries[0]);

                continue;
            }

            $codes = [];
            $labels = [];
            $money = null;
            foreach ($entries as $code) {
                $value = $option->value($code);
                if ($value === null) {
                    continue;
                }

                $codes[] = $code;
                $labels[] = $value->labelFor($context->locale);
                $weight += $value->weightGrams;
                if ($option->affectsVariant) {
                    $valueIds[$option->code] = $value->id;
                }

                [$modifier, $error] = $this->modifier($option, $value, $context);
                if ($error !== null) {
                    $errors[] = $error;
                }
                if ($modifier !== null && ! $modifier->isNone()) {
                    $modifiers[] = $modifier;
                    $money = $modifier->fixed !== null ? ($money === null ? $modifier->fixed : $money->plus($modifier->fixed)) : $money;
                }
            }

            $selected[] = new SelectedOption(
                $option->code,
                $option->nameFor($context->locale),
                $option->type->isMultiple() ? $codes : ($codes[0] ?? ''),
                $option->type->isMultiple() ? $labels : ($labels[0] ?? ''),
                $money,
            );
        }

        return [$selected, $modifiers, $weight, $valueIds, $errors];
    }

    /**
     * @return array{?OptionPriceModifier, ?OptionError}
     */
    private function modifier(OptionDefinition $option, OptionValueDefinition $value, CommerceContext $context): array
    {
        if ($value->priceType === PriceModifierType::None) {
            return [null, null];
        }

        if ($value->priceType === PriceModifierType::Percent) {
            return [new OptionPriceModifier($option->code, $value->code, PriceModifierType::Percent, null, $value->pricePercent), null];
        }

        $currency = $context->currency;
        $amounts = $value->priceAmounts;

        if (isset($amounts[$currency])) {
            $money = Money::ofMinor((int) $amounts[$currency], $currency, $this->currencies->decimals($currency));
        } elseif (isset($amounts[$base = $this->currencies->base()])) {
            try {
                $money = $this->converter->convert(Money::ofMinor((int) $amounts[$base], $base, $this->currencies->decimals($base)), $currency)->money;
            } catch (DomainRuleViolation) {
                return [null, new OptionError($option->code, 'price_unavailable', __('catalog::errors.price_unavailable', ['option' => $option->nameFor($context->locale)]))];
            }
        } else {
            return [null, new OptionError($option->code, 'price_unavailable', __('catalog::errors.price_unavailable', ['option' => $option->nameFor($context->locale)]))];
        }

        return [new OptionPriceModifier($option->code, $value->code, PriceModifierType::Fixed, $money), null];
    }

    /**
     * @param  list<OptionDefinition>  $options
     * @param  array<string, int>  $valueIds  option code → selected value id (variant-defining options only)
     * @param  list<OptionError>  $errors  extended in place when no variant matches
     */
    private function findVariant(Product $product, array $options, array $valueIds, array &$errors, string $locale): ?ProductVariant
    {
        if ($product->type->hasSingleVariant()) {
            return ProductVariant::query()->where('product_id', $product->id)->where('is_default', true)->where('is_active', true)->first();
        }

        $variantOptions = array_filter($options, fn (OptionDefinition $o): bool => $o->affectsVariant);
        if ($variantOptions === []) {
            return null;
        }

        $failed = array_filter($errors, fn (OptionError $e): bool => in_array($e->code, ['required', 'invalid_value', 'value_not_available', 'excluded', 'not_available', 'unknown_option'], true));
        if ($failed !== []) {
            return null;
        }

        if (count($valueIds) < count($variantOptions)) {
            foreach (array_diff_key(array_column($variantOptions, null, 'code'), $valueIds) as $missing) {
                $errors[] = new OptionError($missing->code, 'required', __('catalog::errors.required', ['option' => $missing->nameFor($locale)]));
            }

            return null;
        }

        $variant = ProductVariant::query()
            ->where('product_id', $product->id)
            ->where('combination_hash', CombinationHash::of(array_values($valueIds)))
            ->where('is_active', true)
            ->first();

        if ($variant === null) {
            $errors[] = new OptionError('variant', 'variant_unavailable', __('catalog::errors.variant_unavailable'));
        }

        return $variant;
    }

    /**
     * @param  array<string, mixed>  $selections
     */
    private function hash(int $productId, array $selections): string
    {
        $normalized = [];
        foreach ($selections as $code => $value) {
            $list = array_values(array_filter(array_map('strval', (array) $value), fn (string $v): bool => $v !== ''));
            if ($list !== []) {
                sort($list);
                $normalized[$code] = $list;
            }
        }
        ksort($normalized);

        return hash('sha256', $productId.'|'.json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
