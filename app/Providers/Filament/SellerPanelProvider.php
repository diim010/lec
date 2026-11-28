<?php

declare(strict_types=1);

namespace App\Providers\Filament;

final class SellerPanelProvider extends PartnerPanelProvider
{
    protected string $panelId = 'seller';

    protected string $panelPath = 'seller';
}
