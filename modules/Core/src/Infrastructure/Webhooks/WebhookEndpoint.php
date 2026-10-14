<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property bool $is_active
 * @property int $consecutive_failures
 */
#[Fillable(['name', 'url', 'secret', 'events', 'is_active', 'created_by'])]
#[Hidden(['secret'])]
final class WebhookEndpoint extends Model
{
    use HasPublicId, LogsActivity, SoftDeletes;

    public const DISABLE_AFTER_FAILURES = 20;

    protected $table = 'core_webhook_endpoints';

    protected $attributes = ['is_active' => true, 'consecutive_failures' => 0, 'events' => '["*"]'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
            'last_success_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // The secret is never written to the audit log.
        return LogOptions::defaults()->logOnly(['name', 'url', 'events', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSubscribedTo(Builder $query, string $event): Builder
    {
        return $query->where('is_active', true)->where(function (Builder $q) use ($event): void {
            $q->whereJsonContains('events', $event)->orWhereJsonContains('events', '*');
        });
    }
}
