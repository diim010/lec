<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['link_id', 'keyword_id', 'click_key', 'occurred_at'])]
final class ClickEvent extends Model
{
    protected $table = 'social_click_events';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
