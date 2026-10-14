<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\OptionFactory;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * Global option library entry (Color, Size, Engraving) reused across products.
 */
#[Fillable(['code', 'name', 'help_text', 'type', 'config', 'is_active', 'sort'])]
final class Option extends Model
{
    /** @use HasFactory<OptionFactory> */
    use HasFactory;

    use HasPublicId, HasTranslations, LogsActivity, SoftDeletes;

    protected $table = 'catalog_options';

    /** @var list<string> */
    public array $translatable = ['name', 'help_text'];

    protected $attributes = ['type' => 'select', 'config' => '{}', 'help_text' => '{}', 'is_active' => true, 'sort' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => OptionType::class, 'config' => 'array', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'name', 'type', 'config', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return HasMany<OptionValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(OptionValue::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<ProductOption, $this>
     */
    public function productOptions(): HasMany
    {
        return $this->hasMany(ProductOption::class);
    }
}
