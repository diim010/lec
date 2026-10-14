<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

final readonly class OptionError implements \JsonSerializable
{
    public function __construct(
        public string $option,
        public string $code,
        public string $message,
    ) {}

    /**
     * @return array{option: string, code: string, message: string}
     */
    public function jsonSerialize(): array
    {
        return ['option' => $this->option, 'code' => $this->code, 'message' => $this->message];
    }
}
