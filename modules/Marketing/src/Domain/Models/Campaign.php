<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Marketing\Database\Factories\CampaignFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'channel', 'starts_at', 'ends_at', 'is_active'])]
final class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'mkt_campaigns';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['channel' => 'onsite', 'is_active' => true];

    protected static function newFactory(): CampaignFactory
    {
        return CampaignFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsToMany<Promotion, $this>
     */
    public function promotions(): BelongsToMany
    {
        return $this->belongsToMany(Promotion::class, 'mkt_campaign_promotions');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'channel', 'starts_at', 'ends_at', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
