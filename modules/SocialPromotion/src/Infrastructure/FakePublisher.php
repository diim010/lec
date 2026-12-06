<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Infrastructure;

use Modules\SocialPromotion\Domain\Contracts\PostPublisher;
use Modules\SocialPromotion\Domain\ValueObjects\PostPublicationPayload;
use Modules\SocialPromotion\Domain\ValueObjects\PublicationReceipt;

/**
 * Local deterministic publisher. It never performs a network call: real platform
 * adapters can replace this binding without changing the publishing workflow.
 */
final class FakePublisher implements PostPublisher
{
    public function publish(PostPublicationPayload $payload): PublicationReceipt
    {
        if ($payload->caption === '') {
            return PublicationReceipt::failure('empty_caption');
        }

        return PublicationReceipt::success('fake-'.hash('sha256', $payload->postId.$payload->channelCode.$payload->linkUrl.$payload->scheduledAt));
    }
}
