<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure;

use Modules\Localization\Application\Data\ChannelData;
use Modules\Localization\Domain\Contracts\ChannelDirectory;
use Modules\Localization\Domain\Models\Channel;

final class EloquentChannelDirectory implements ChannelDirectory
{
    public function find(int $channelId): ?ChannelData
    {
        return $this->map(Channel::query()->where('is_active', true)->find($channelId));
    }

    public function findByCode(string $code): ?ChannelData
    {
        return $this->map(Channel::query()->where('is_active', true)->where('code', $code)->first());
    }

    public function findByHostname(string $host): ?ChannelData
    {
        return $this->map(Channel::query()->where('is_active', true)->where('hostname', strtolower($host))->first());
    }

    public function default(): ChannelData
    {
        $channel = Channel::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();

        if ($channel === null) {
            throw new \LogicException('No active sales channel configured. Run the Localization seeder or create a channel.');
        }

        return self::toData($channel);
    }

    private function map(?Channel $channel): ?ChannelData
    {
        return $channel ? self::toData($channel) : null;
    }

    public static function toData(Channel $channel): ChannelData
    {
        return new ChannelData(
            id: $channel->id,
            publicId: (string) $channel->public_id,
            code: $channel->code,
            name: (string) $channel->getTranslation('name', app()->getLocale()),
            type: $channel->type,
            defaultLocale: $channel->default_locale,
            locales: array_values($channel->locales),
            defaultCurrency: $channel->default_currency,
            currencies: array_values($channel->currencies),
            taxMode: $channel->tax_mode,
            taxAddressBasis: $channel->tax_address_basis,
            countryCodes: array_values($channel->country_codes),
            originAddress: $channel->origin_address,
        );
    }
}
