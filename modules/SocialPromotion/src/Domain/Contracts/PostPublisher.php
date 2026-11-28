<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Contracts;

use Modules\SocialPromotion\Domain\ValueObjects\PostPublicationPayload;
use Modules\SocialPromotion\Domain\ValueObjects\PublicationReceipt;

/**
 * Boundary for a platform adapter. The default binding is a local fake that
 * never performs a network call (ADR-0012: no silent irreversible publishing).
 */
interface PostPublisher
{
    public function publish(PostPublicationPayload $payload): PublicationReceipt;
}
