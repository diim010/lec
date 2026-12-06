<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\SocialPromotion\Database\Factories\AudienceFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'description', 'locale', 'segment_codes', 'include_keywords', 'negative_keywords', 'consent_required', 'estimated_size', 'is_active'])]
final class Audience extends Model
{
    /** @use HasFactory<AudienceFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'social_audiences';

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $attributes = [
        'locale' => 'en',
        'segment_codes' => '[]',
        'include_keywords' => '[]',
        'negative_keywords' => '[]',
        'consent_required' => true,
        'estimated_size' => 0,
        'is_active' => true,
    ];

    protected static function newFactory(): AudienceFactory
    {
        return AudienceFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'segment_codes' => 'array',
            'include_keywords' => 'array',
            'negative_keywords' => 'array',
            'consent_required' => 'boolean',
            'estimated_size' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'segment_codes', 'include_keywords', 'negative_keywords', 'consent_required'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
