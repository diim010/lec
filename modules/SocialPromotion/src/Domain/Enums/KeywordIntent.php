<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum KeywordIntent: string implements HasColor, HasLabel
{
    case Include = 'include';
    case Negative = 'negative';

    public function getLabel(): string
    {
        return __('social::enums.keyword_intent.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Include => 'success',
            self::Negative => 'danger',
        };
    }
}
