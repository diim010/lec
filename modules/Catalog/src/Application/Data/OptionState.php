<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

/**
 * What the configurator UI should do with an option given the current selection.
 */
final readonly class OptionState implements \JsonSerializable
{
    /**
     * @param  list<string>|null  $allowedValues  value codes still selectable; null for free-form options
     */
    public function __construct(
        public bool $visible,
        public bool $required,
        public ?array $allowedValues,
    ) {}

    /**
     * @return array{visible: bool, required: bool, allowed_values: list<string>|null}
     */
    public function jsonSerialize(): array
    {
        return ['visible' => $this->visible, 'required' => $this->required, 'allowed_values' => $this->allowedValues];
    }
}
