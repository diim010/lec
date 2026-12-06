<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ChannelPlatform: string implements HasColor, HasLabel
{
    case Website = 'website';
    case Telegram = 'telegram';
    case Vkontakte = 'vk';
    case Linkedin = 'linkedin';
    case X = 'x';

    public function getLabel(): string
    {
        return __('social::enums.platform.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Website => 'info',
            self::Telegram => 'primary',
            self::Vkontakte => 'primary',
            self::Linkedin => 'info',
            self::X => 'gray',
        };
    }
}
