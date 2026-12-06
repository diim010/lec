<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['article_id', 'version', 'title', 'excerpt', 'body', 'seo_title', 'seo_description', 'editor_id', 'reason'])]
final class ArticleRevision extends Model
{
    protected $table = 'social_article_revisions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'title' => 'array',
            'excerpt' => 'array',
            'body' => 'array',
            'seo_title' => 'array',
            'seo_description' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
