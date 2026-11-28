<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ArticleStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Review = 'review';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return __('social::enums.article_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Archived => 'gray',
            self::Review => 'warning',
            self::Approved, self::Scheduled => 'info',
            self::Published => 'success',
        };
    }
}
