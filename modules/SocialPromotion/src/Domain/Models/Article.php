<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\SocialPromotion\Database\Factories\ArticleFactory;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['locale', 'slug', 'title', 'excerpt', 'body', 'content_format', 'seo_title', 'seo_description', 'canonical_url', 'cover_url', 'related_product_ids', 'is_featured', 'allow_comments'])]
final class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'social_articles';

    /** @var list<string> */
    public array $translatable = ['title', 'excerpt', 'body', 'seo_title', 'seo_description'];

    protected $attributes = [
        'locale' => 'en',
        'status' => 'draft',
        'content_format' => 'markdown',
        'excerpt' => '{}',
        'body' => '{}',
        'seo_title' => '{}',
        'seo_description' => '{}',
        'related_product_ids' => '[]',
        'version' => 1,
        'is_featured' => false,
        'allow_comments' => false,
        'reading_minutes' => 0,
        'views_count' => 0,
    ];

    protected static function newFactory(): ArticleFactory
    {
        return ArticleFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ArticleStatus::class,
            'related_product_ids' => 'array',
            'is_featured' => 'boolean',
            'allow_comments' => 'boolean',
            'reading_minutes' => 'integer',
            'views_count' => 'integer',
            'version' => 'integer',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ArticleRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(ArticleRevision::class);
    }

    /**
     * @return BelongsToMany<Keyword, $this>
     */
    public function keywords(): BelongsToMany
    {
        return $this->belongsToMany(Keyword::class, 'social_article_keywords')->withPivot('position');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['slug', 'status', 'published_at', 'version', 'is_featured'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
