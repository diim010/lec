<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PublicationStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Review = 'review';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case Failed = 'failed';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return __('social::enums.post_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Review => 'warning',
            self::Approved, self::Scheduled => 'info',
            self::Publishing => 'primary',
            self::Published => 'success',
            self::Failed => 'danger',
            self::Archived => 'gray',
        };
    }
}
