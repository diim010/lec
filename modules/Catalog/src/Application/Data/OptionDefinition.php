<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Catalog\Domain\Enums\OptionType;

/**
 * An option as configured on one product: type, required/variant flags, validation config and the allowed values.
 */
final readonly class OptionDefinition
{
    /**
     * @param  array<string, string>  $name  locale => text
     * @param  array<string, mixed>  $config  min/max/step/max_length/regex/...
     * @param  list<OptionValueDefinition>  $values
     */
    public function __construct(
        public int $optionId,
        public string $code,
        public array $name,
        public OptionType $type,
        public bool $isRequired,
        public bool $affectsVariant,
        public array $config,
        public array $values,
    ) {}

    public function nameFor(string $locale, string $fallback = 'en'): string
    {
        $names = $this->name;

        return $names[$locale] ?? $names[$fallback] ?? (string) (reset($names) ?: $this->code);
    }

    public function value(string $code): ?OptionValueDefinition
    {
        foreach ($this->values as $value) {
            if ($value->code === $code) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function valueCodes(): array
    {
        return array_map(fn (OptionValueDefinition $v): string => $v->code, $this->values);
    }
}
