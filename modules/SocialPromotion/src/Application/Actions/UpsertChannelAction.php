<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Services\TargetUrlGuard;

final class UpsertChannelAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?Channel $channel, array $data): Channel
    {
        $attributes = Arr::only($data, [
            'code', 'name', 'platform', 'status', 'timezone', 'locale', 'reach_factor', 'base_url', 'is_active',
        ]);

        if (isset($attributes['base_url']) && filled($attributes['base_url'])) {
            $guard = new TargetUrlGuard((array) config('social.allowed_hosts', []));
            if (! $guard->allows((string) $attributes['base_url'])) {
                throw new DomainRuleViolation('Channel base URL host is not allowlisted.', status: 422);
            }
        }

        $channel ??= new Channel;
        $channel->fill($attributes);
        $channel->save();

        return $channel;
    }
}
