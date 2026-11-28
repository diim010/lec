<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;

final class ImpersonationGrant extends Model
{
    use HasPublicId;

    protected $table = 'identity_impersonations';

    /** @var list<string> */
    protected $fillable = [
        'actor_id',
        'target_id',
        'source_panel',
        'target_panel',
        'guard',
        'session_id_hash',
        'started_at',
        'expires_at',
        'ended_at',
        'end_reason',
        'ip',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }

    public function isActiveAt(CarbonInterface $now): bool
    {
        return $this->ended_at === null
            && $this->expires_at !== null
            && $this->expires_at->greaterThan($now);
    }
}
