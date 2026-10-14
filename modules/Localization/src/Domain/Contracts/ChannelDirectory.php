<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Contracts;

use Modules\Localization\Application\Data\ChannelData;

interface ChannelDirectory
{
    public function find(int $channelId): ?ChannelData;

    public function findByCode(string $code): ?ChannelData;

    public function findByHostname(string $host): ?ChannelData;

    public function default(): ChannelData;
}
