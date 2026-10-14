<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Actions;

use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Models\OptionRule;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Services\ConditionEvaluator;
use Modules\Catalog\Infrastructure\ProductOptionLoader;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Creates/updates an option rule after checking that its condition is well-formed and that every
 * option / value it mentions is configured on the product.
 */
final class SaveOptionRule extends Action
{
    public function __construct(
        private readonly ConditionEvaluator $conditions,
        private readonly ProductOptionLoader $loader,
    ) {}

    /**
     * @param  array{type: OptionRuleType|string, condition: array<string, mixed>, target: array{option: string, values?: list<string>|null}, message?: array<string, string>, priority?: int, is_active?: bool}  $data
     */
    public function handle(Product $product, array $data, ?OptionRule $rule = null): OptionRule
    {
        $this->conditions->assertValid($data['condition']);

        $options = collect($this->loader->options($product))->keyBy(fn ($o) => $o->code);
        $target = $data['target'];

        $unknown = array_diff([...$this->conditions->referencedOptions($data['condition']), $target['option']], $options->keys()->all());
        if ($unknown !== []) {
            throw new DomainRuleViolation(__('catalog::errors.rule_unknown_option', ['options' => implode(', ', $unknown)]), 'rule_unknown_option');
        }

        if (! empty($target['values'])) {
            $missing = array_diff($target['values'], $options[$target['option']]->valueCodes());
            if ($missing !== []) {
                throw new DomainRuleViolation(__('catalog::errors.rule_unknown_value', ['values' => implode(', ', $missing)]), 'rule_unknown_value');
            }
        }

        $rule ??= new OptionRule(['product_id' => $product->id]);
        $rule->fill([
            'type' => $data['type'],
            'condition' => $data['condition'],
            'target' => ['option' => $target['option'], 'values' => ! empty($target['values']) ? array_values($target['values']) : null],
            'priority' => $data['priority'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);
        if (isset($data['message'])) {
            $rule->setTranslations('message', array_filter($data['message']));
        }
        $rule->save();

        return $rule;
    }
}
