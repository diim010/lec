<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Modules\Core\Application\Action;
use Modules\SocialPromotion\Domain\Models\Audience;

final class UpsertAudienceAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?Audience $audience, array $data): Audience
    {
        $audience ??= new Audience;
        $audience->fill(Arr::only($data, [
            'code', 'name', 'description', 'locale', 'segment_codes', 'include_keywords',
            'negative_keywords', 'consent_required', 'estimated_size', 'is_active',
        ]));
        $audience->save();

        return $audience;
    }
}
