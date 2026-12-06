<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\SocialPromotion\Database\Factories\KeywordFactory;
use Modules\SocialPromotion\Domain\Enums\KeywordIntent;
use Modules\SocialPromotion\Domain\Enums\KeywordMatchType;

#[Fillable(['phrase', 'normalized', 'locale', 'match_type', 'intent', 'topic', 'weight', 'is_active'])]
final class Keyword extends Model
{
    /** @use HasFactory<KeywordFactory> */
    use HasFactory, HasPublicId;

    protected $table = 'social_keywords';

    protected $attributes = [
        'locale' => 'en',
        'match_type' => 'broad',
        'intent' => 'include',
        'weight' => 100,
        'is_active' => true,
    ];

    protected static function newFactory(): KeywordFactory
    {
        return KeywordFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'match_type' => KeywordMatchType::class,
            'intent' => KeywordIntent::class,
            'weight' => 'integer',
            'usage_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
