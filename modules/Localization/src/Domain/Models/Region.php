<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Domain\Concerns\HasPublicId;
use Spatie\Translatable\HasTranslations;

#[Fillable(['country_code', 'code', 'name'])]
final class Region extends Model
{
    use HasPublicId, HasTranslations;

    protected $table = 'loc_regions';

    /** @var list<string> */
    public array $translatable = ['name'];

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }
}
