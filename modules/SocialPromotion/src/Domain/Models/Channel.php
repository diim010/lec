<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\SocialPromotion\Database\Factories\ChannelFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'platform', 'status', 'timezone', 'locale', 'reach_factor', 'base_url', 'is_active'])]
final class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'social_channels';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = [
        'platform' => 'website',
        'status' => 'draft',
        'timezone' => 'UTC',
        'locale' => 'en',
        'reach_factor' => 100,
        'is_active' => true,
    ];

    protected static function newFactory(): ChannelFactory
    {
        return ChannelFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['reach_factor' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'platform', 'status', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
