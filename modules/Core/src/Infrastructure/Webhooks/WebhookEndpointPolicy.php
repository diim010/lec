<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

use Modules\Core\Authorization\ResourcePolicy;

final class WebhookEndpointPolicy extends ResourcePolicy
{
    protected string $prefix = 'core.webhooks';
}
