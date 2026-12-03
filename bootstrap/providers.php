<?php

declare(strict_types=1);

use App\Providers\AccessServiceProvider;
use App\Providers\ApiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\KnowledgeServiceProvider;
use App\Providers\LocalisationServiceProvider;
use App\Providers\McpOAuthServiceProvider;
use App\Providers\ModelConventionsServiceProvider;
use App\Providers\OperationsServiceProvider;
use App\Providers\PaymentsServiceProvider;

return [
    AppServiceProvider::class,
    AccessServiceProvider::class,
    ApiServiceProvider::class,
    McpOAuthServiceProvider::class,
    AdminPanelProvider::class,
    ModelConventionsServiceProvider::class,
    LocalisationServiceProvider::class,
    OperationsServiceProvider::class,
    PaymentsServiceProvider::class,
    KnowledgeServiceProvider::class,
    HorizonServiceProvider::class,
];
