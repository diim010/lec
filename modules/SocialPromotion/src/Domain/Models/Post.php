<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\SocialPromotion\Database\Factories\PostFactory;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['slug', 'channel_id', 'campaign_code', 'audience_id', 'title', 'caption', 'media', 'link_url', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'])]
final class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'social_posts';

    /** @var list<string> */
    public array $translatable = ['title', 'caption'];

    protected $attributes = [
        'status' => 'draft',
        'caption' => '{}',
        'media' => '[]',
        'estimated_reach' => 0,
        'actual_reach' => 0,
        'impressions' => 0,
        'clicks' => 0,
        'engagements' => 0,
    ];

    protected static function newFactory(): PostFactory
    {
        return PostFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PublicationStatus::class,
            'media' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'approved_at' => 'datetime',
            'estimated_reach' => 'integer',
            'actual_reach' => 'integer',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'engagements' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<Audience, $this>
     */
    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    /**
     * @return BelongsToMany<Keyword, $this>
     */
    public function keywords(): BelongsToMany
    {
        return $this->belongsToMany(Keyword::class, 'social_post_keywords')->withPivot('position');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['slug', 'status', 'scheduled_at', 'published_at', 'approved_by', 'approved_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
