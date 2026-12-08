<?php

use Illuminate\Support\Facades\Route;
use Modules\Salary\Http\Controllers\Web\SalaryController;

Route::middleware(['auth'])
    ->prefix('admin/salaries')
    ->name('salary.')
    ->group(function () {
        Route::get('/', [SalaryController::class, 'index'])
            ->name('index')
            ->middleware('permission:salary.view');
        Route::get('/export', [SalaryController::class, 'export'])
            ->name('export')
            ->middleware('permission:salary.view');
        Route::get('/types', [SalaryController::class, 'types'])
            ->name('types')
            ->middleware('permission:salary.manage');
        Route::post('/allowance-types', [SalaryController::class, 'storeAllowanceType'])
            ->name('allowance-types.store')
            ->middleware('permission:salary.manage');
        Route::patch('/allowance-types/{type}/toggle', [SalaryController::class, 'toggleAllowanceType'])
            ->name('allowance-types.toggle')
            ->whereNumber('type')
            ->middleware('permission:salary.manage');
        Route::post('/deduction-types', [SalaryController::class, 'storeDeductionType'])
            ->name('deduction-types.store')
            ->middleware('permission:salary.manage');
        Route::patch('/deduction-types/{type}/toggle', [SalaryController::class, 'toggleDeductionType'])
            ->name('deduction-types.toggle')
            ->whereNumber('type')
            ->middleware('permission:salary.manage');

        Route::get('/employees/{employee}', [SalaryController::class, 'employee'])
            ->name('employee')
            ->whereNumber('employee')
            ->middleware('permission:salary.view');
        Route::post('/employees/{employee}/base-salary', [SalaryController::class, 'storeBaseSalary'])
            ->name('base-salary.store')
            ->whereNumber('employee')
            ->middleware('permission:salary.manage');
        Route::post('/employees/{employee}/allowances', [SalaryController::class, 'storeAllowance'])
            ->name('allowances.store')
            ->whereNumber('employee')
            ->middleware('permission:salary.manage');
        Route::post('/employees/{employee}/allowances/{type}/remove', [SalaryController::class, 'removeAllowance'])
            ->name('allowances.remove')
            ->whereNumber('employee')
            ->whereNumber('type')
            ->middleware('permission:salary.manage');

        Route::post('/employees/{employee}/periods/{period}/draft', [SalaryController::class, 'createDraft'])
            ->name('drafts.store')
            ->whereNumber('employee')
            ->where('period', '\d{4}-(0[1-9]|1[0-2])')
            ->middleware('permission:salary.manage');
        Route::get('/slips/{slip}', [SalaryController::class, 'showSlip'])
            ->name('slips.show')
            ->whereNumber('slip')
            ->middleware('permission:salary.view');
        Route::post('/slips/{slip}/deductions', [SalaryController::class, 'storeDeduction'])
            ->name('slips.deductions.store')
            ->whereNumber('slip')
            ->middleware('permission:salary.manage');
        Route::delete('/slips/{slip}/deductions/{item}', [SalaryController::class, 'removeDeduction'])
            ->name('slips.deductions.remove')
            ->whereNumber('slip')
            ->whereNumber('item')
            ->middleware('permission:salary.manage');
        Route::post('/slips/{slip}/publish', [SalaryController::class, 'publish'])
            ->name('slips.publish')
            ->whereNumber('slip')
            ->middleware('permission:salary.publish');
        Route::post('/slips/{slip}/adjustments', [SalaryController::class, 'storeAdjustment'])
            ->name('slips.adjustments.store')
            ->whereNumber('slip')
            ->middleware('permission:salary.manage');
    });
