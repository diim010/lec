<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

/**
 * A customer's (or manager's) option selection. Keys are option codes; values are value codes
 * (select/radio/swatch), lists of value codes (checkbox) or raw entries (text/number/date/file ref).
 */
final readonly class ConfigurationInput
{
    /**
     * @param  array<string, scalar|list<scalar>|null>  $selections
     */
    public function __construct(
        public array $selections = [],
        public string $quantity = '1',
    ) {}

    /**
     * @param  array<string, mixed>  $payload  e.g. the validated API body
     */
    public static function fromArray(array $payload): self
    {
        $selections = [];
        foreach ((array) ($payload['selections'] ?? $payload['options'] ?? []) as $code => $value) {
            $selections[(string) $code] = is_array($value) ? array_values(array_map('strval', array_filter($value, 'is_scalar'))) : (is_scalar($value) ? (string) $value : null);
        }

        return new self($selections, (string) ($payload['quantity'] ?? '1'));
    }
}
