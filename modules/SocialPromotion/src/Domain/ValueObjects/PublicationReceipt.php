<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\ValueObjects;

final readonly class PublicationReceipt
{
    public function __construct(
        public bool $successful,
        public ?string $externalId,
        public ?string $error = null,
    ) {}

    public static function success(string $externalId): self
    {
        return new self(true, $externalId);
    }

    public static function failure(string $error): self
    {
        return new self(false, null, $error);
    }
}
