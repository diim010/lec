<?php

declare(strict_types=1);

namespace App\Filament\Partner\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Domain\Enums\PartnerType;
use Modules\Identity\Domain\Models\User;

final class PartnerDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected string $view = 'filament.pages.partner-dashboard';

    public function getTitle(): string
    {
        return __('identity::panels.dashboard_title');
    }

    public function partnerType(): ?PartnerType
    {
        $user = auth()->user();

        return $user instanceof User ? PartnerPanels::typeFor($user) : null;
    }
}
