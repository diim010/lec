<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Application\Action;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Domain\Models\Link;

final class RecordClickAction extends Action
{
    public function handle(Link $link, string $clickKey, ?int $keywordId = null): ClickEvent
    {
        return ClickEvent::query()->firstOrCreate(
            [
                'link_id' => $link->id,
                'click_key' => $clickKey,
            ],
            [
                'keyword_id' => $keywordId,
                'occurred_at' => Carbon::now(),
            ],
        );
    }
}
