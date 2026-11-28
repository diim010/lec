<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Marketing\Database\Factories\SegmentFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'conditions', 'is_active'])]
final class Segment extends Model
{
    /** @use HasFactory<SegmentFactory> */
    use HasFactory, HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'mkt_segments';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['conditions' => '[]', 'is_active' => true];

    protected static function newFactory(): SegmentFactory
    {
        return SegmentFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['conditions' => 'array', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<SegmentMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(SegmentMember::class, 'segment_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'conditions', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
