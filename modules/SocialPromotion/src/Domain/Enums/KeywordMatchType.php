<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

enum KeywordMatchType: string implements HasLabel
{
    case Exact = 'exact';
    case Phrase = 'phrase';
    case Broad = 'broad';

    public function getLabel(): string
    {
        return __('social::enums.match_type.'.$this->value);
    }

    public function specificity(): int
    {
        return match ($this) {
            self::Exact => 3,
            self::Phrase => 2,
            self::Broad => 1,
        };
    }
}
