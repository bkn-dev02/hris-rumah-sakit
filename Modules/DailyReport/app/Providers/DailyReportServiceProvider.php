<?php

namespace Modules\DailyReport\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\DailyReport\Contracts\Repositories\DailyReportRepositoryInterface;
use Modules\DailyReport\Contracts\Services\DailyReportServiceInterface;
use Modules\DailyReport\Repositories\DailyReportRepository;
use Modules\DailyReport\Services\DailyReportService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DailyReportServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'DailyReport';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'dailyreport';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }

    public function register(): void
    {
        parent::register();

        $this->app->bind(DailyReportRepositoryInterface::class, DailyReportRepository::class);
        $this->app->bind(DailyReportServiceInterface::class, DailyReportService::class);
    }
}
