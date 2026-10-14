<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Localization\Domain\Enums\UnitDimension;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'symbol', 'dimension', 'base_unit_id', 'factor', 'precision'])]
final class UnitOfMeasure extends Model
{
    use HasPublicId, HasTranslations;

    protected $table = 'loc_units_of_measure';

    /** @var list<string> */
    public array $translatable = ['name', 'symbol'];

    protected $attributes = ['dimension' => 'count', 'factor' => '1', 'precision' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['dimension' => UnitDimension::class, 'factor' => 'decimal:10', 'precision' => 'integer'];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_unit_id');
    }
}
