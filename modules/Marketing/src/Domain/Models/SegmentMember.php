<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SegmentMember extends Model
{
    /** @use HasFactory<Factory<SegmentMember>> */
    use HasFactory;

    protected $table = 'mkt_segment_members';

    /** @var list<string> */
    protected $fillable = ['segment_id', 'customer_id', 'joined_at'];

    public $timestamps = false;

    /**
     * @return BelongsTo<Segment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class, 'segment_id');
    }
}
