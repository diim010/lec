<?php

declare(strict_types=1);

namespace Modules\Tax\Application\Data;

use JsonSerializable;
use Modules\Tax\Domain\Enums\TaxIdStatus;

final readonly class TaxIdValidationResult implements JsonSerializable
{
    /**
     * @param  array<string, mixed>  $raw  provider response (diagnostics only)
     */
    public function __construct(
        public TaxIdStatus $status,
        public ?string $name = null,
        public ?string $address = null,
        public array $raw = [],
    ) {}

    public static function unavailable(): self
    {
        return new self(TaxIdStatus::Unavailable);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['status' => $this->status->value, 'name' => $this->name, 'address' => $this->address];
    }
}
