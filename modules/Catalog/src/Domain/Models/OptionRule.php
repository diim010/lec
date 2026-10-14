<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

/**
 * Dependency between options of one product. `condition` is a tree of
 * {"all":[...]}/{"any":[...]}/{"option":"code","in":[...]} nodes; `target` is
 * {"option":"code","values":[...]|null} (null = the whole option).
 */
#[Fillable(['product_id', 'type', 'condition', 'target', 'message', 'priority', 'is_active'])]
final class OptionRule extends Model
{
    use HasPublicId, HasTranslations;

    protected $table = 'catalog_option_rules';

    /** @var list<string> */
    public array $translatable = ['message'];

    protected $attributes = ['priority' => 0, 'is_active' => true, 'message' => '{}'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => OptionRuleType::class, 'condition' => 'array', 'target' => 'array', 'priority' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
