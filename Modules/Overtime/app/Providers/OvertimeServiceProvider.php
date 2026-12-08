<?php

namespace Modules\Overtime\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Overtime\Console\Commands\ExpireOvertimeRequests;
use Modules\Overtime\Contracts\Repositories\OvertimeRepositoryInterface;
use Modules\Overtime\Contracts\Services\OvertimeServiceInterface;
use Modules\Overtime\Repositories\OvertimeRepository;
use Modules\Overtime\Services\OvertimeService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class OvertimeServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Overtime';

    protected string $nameLower = 'overtime';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    protected array $commands = [
        ExpireOvertimeRequests::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(OvertimeRepositoryInterface::class, OvertimeRepository::class);
        $this->app->bind(OvertimeServiceInterface::class, OvertimeService::class);
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('overtime:expire-pending')->daily();
    }
}
