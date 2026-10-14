<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;

/**
 * @property int $id
 * @property int $endpoint_id
 * @property string $message_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status pending|succeeded|failed|dead
 * @property int $attempts
 * @property ?int $response_status
 */
final class WebhookDelivery extends Model
{
    use HasPublicId;

    protected $table = 'core_webhook_deliveries';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'next_attempt_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id');
    }
}
