<?php

use App\Providers\AppServiceProvider;
use App\Providers\ControlTowerServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\IntegrationsServiceProvider;
use App\Providers\MarketingTriggersServiceProvider;
use App\Providers\MessageTemplatesServiceProvider;
use App\Providers\OpsServiceProvider;
use App\Providers\PrepTimeServiceProvider;
use App\Providers\ReportsServiceProvider;
use App\Providers\WhatsAppServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    HorizonServiceProvider::class,
    WhatsAppServiceProvider::class,
    MarketingTriggersServiceProvider::class,
    ControlTowerServiceProvider::class,
    ReportsServiceProvider::class,
    PrepTimeServiceProvider::class,
    OpsServiceProvider::class,
    IntegrationsServiceProvider::class,
    MessageTemplatesServiceProvider::class,
];
