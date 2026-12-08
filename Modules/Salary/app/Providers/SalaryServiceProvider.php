<?php

namespace Modules\Salary\Providers;

use Modules\Salary\Contracts\Services\SalaryServiceInterface;
use Modules\Salary\Services\SalaryService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SalaryServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Salary';

    protected string $nameLower = 'salary';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(SalaryServiceInterface::class, SalaryService::class);
    }
}
