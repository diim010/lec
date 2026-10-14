<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum OptionRuleType: string implements HasColor, HasDescription, HasLabel
{
    /** If the condition holds, the target (option or some of its values) must be selected. */
    case Requires = 'requires';
    /** If the condition holds, the target is forbidden (also prunes generated variants). */
    case Excludes = 'excludes';
    /** The target is visible/allowed only while the condition holds. */
    case ShowsIf = 'shows_if';

    public function getLabel(): string
    {
        return __('catalog::enums.rule_type.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('catalog::enums.rule_type_hint.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requires => 'warning',
            self::Excludes => 'danger',
            self::ShowsIf => 'info',
        };
    }
}
