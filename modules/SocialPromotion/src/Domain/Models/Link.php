<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\SocialPromotion\Database\Factories\LinkFactory;

#[Fillable(['slug', 'target_url', 'post_id', 'article_id', 'utm', 'is_active'])]
final class Link extends Model
{
    /** @use HasFactory<LinkFactory> */
    use HasFactory, HasPublicId;

    protected $table = 'social_links';

    protected $attributes = ['utm' => '{}', 'is_active' => true];

    protected static function newFactory(): LinkFactory
    {
        return LinkFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['utm' => 'array', 'is_active' => 'boolean'];
    }
}
