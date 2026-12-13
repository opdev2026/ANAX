<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\DriverPanelProvider;
use App\Providers\Filament\PosPanelProvider;
use App\Providers\Filament\WarehousePanelProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    PosPanelProvider::class,
    WarehousePanelProvider::class,
    DriverPanelProvider::class,
];
