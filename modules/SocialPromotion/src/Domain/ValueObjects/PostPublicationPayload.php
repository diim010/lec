<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\ValueObjects;

/**
 * Everything a platform adapter is allowed to see. No customer data, no
 * credentials and no internal identifiers are part of this contract.
 */
final readonly class PostPublicationPayload
{
    /**
     * @param  list<array{url: string, alt: string, type: string}>  $media
     * @param  array<string, string>  $utm
     */
    public function __construct(
        public string $postId,
        public string $channelCode,
        public string $platform,
        public string $locale,
        public string $caption,
        public array $media,
        public array $utm,
        public ?string $linkUrl,
        public ?string $scheduledAt,
    ) {}
}
