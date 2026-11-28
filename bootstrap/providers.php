<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\DealerPanelProvider;
use App\Providers\Filament\DistributorPanelProvider;
use App\Providers\Filament\SellerPanelProvider;
use App\Providers\ModulesServiceProvider;

return [
    AppServiceProvider::class,
    ModulesServiceProvider::class,
    AdminPanelProvider::class,
    DealerPanelProvider::class,
    DistributorPanelProvider::class,
    SellerPanelProvider::class,
];
