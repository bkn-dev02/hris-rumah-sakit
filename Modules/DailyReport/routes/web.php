<?php

use Illuminate\Support\Facades\Route;
use Modules\DailyReport\Http\Controllers\Web\DailyReportController;

Route::middleware(['auth'])
    ->prefix('daily-reports')
    ->name('dailyreport.admin.')
    ->group(function () {
        Route::get('/', [DailyReportController::class, 'index'])
            ->name('index')
            ->middleware('permission:daily-reports.view');

        Route::get('/export/pdf', [DailyReportController::class, 'exportPdf'])
            ->name('export-pdf')
            ->middleware('permission:daily-reports.view');

        Route::get('/{id}', [DailyReportController::class, 'show'])
            ->name('show')
            ->middleware('permission:daily-reports.view');
    });
