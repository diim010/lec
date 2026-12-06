<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['scope_type', 'scope_id', 'date', 'reach', 'impressions', 'clicks', 'engagements', 'source', 'source_ref'])]
final class ReachSnapshot extends Model
{
    protected $table = 'social_reach_snapshots';

    public $timestamps = false;

    protected $attributes = [
        'source' => 'manual',
        'source_ref' => '',
        'clicks' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'reach' => 'integer',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'engagements' => 'integer',
        ];
    }
}
