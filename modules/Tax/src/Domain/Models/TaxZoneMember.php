<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['zone_id', 'country_code', 'region_code', 'postcode_pattern'])]
final class TaxZoneMember extends Model
{
    protected $table = 'tax_zone_members';

    /**
     * @return BelongsTo<TaxZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(TaxZone::class, 'zone_id');
    }

    /**
     * Short human label: "RU", "US-CA", "RU 75*".
     */
    public function label(): string
    {
        return trim($this->country_code.($this->region_code ? '-'.$this->region_code : '').($this->postcode_pattern ? ' '.$this->postcode_pattern : ''));
    }
}
