<?php

use App\Modules\Hrm\Http\Controllers\AttendanceController;
use App\Modules\Hrm\Http\Controllers\EmployeeController;
use App\Modules\Hrm\Http\Controllers\LeaveController;
use App\Modules\Hrm\Http\Controllers\MyHrController;
use App\Modules\Hrm\Http\Controllers\PayrollController;
use Illuminate\Support\Facades\Route;

Route::middleware('panel:studio')->prefix('studio/hrm')->group(function () {
    Route::middleware('can:hrm.view')->group(function () {
        Route::get('options', [EmployeeController::class, 'options']);
        Route::get('employees', [EmployeeController::class, 'index']);
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee');
        Route::get('employees/{employee}/photo', [EmployeeController::class, 'photo'])->whereNumber('employee');
        Route::get('employees/{employee}/leave-balance', [LeaveController::class, 'balance'])->whereNumber('employee');
        Route::get('attendance', [AttendanceController::class, 'day']);
        Route::get('attendance/month', [AttendanceController::class, 'month']);
        Route::get('holidays', [AttendanceController::class, 'holidays']);
        Route::get('leaves', [LeaveController::class, 'index']);
    });
    Route::middleware('can:hrm.manage')->group(function () {
        Route::post('employees', [EmployeeController::class, 'store']);
        Route::put('employees/{employee}', [EmployeeController::class, 'update'])->whereNumber('employee');
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->whereNumber('employee');
        Route::post('employees/{employee}/photo', [EmployeeController::class, 'storePhoto'])->whereNumber('employee');
        Route::delete('employees/{employee}/photo', [EmployeeController::class, 'destroyPhoto'])->whereNumber('employee');
        Route::post('attendance', [AttendanceController::class, 'set']);
        Route::post('attendance/import', [AttendanceController::class, 'import']);
        Route::post('holidays', [AttendanceController::class, 'storeHoliday']);
        Route::delete('holidays/{holiday}', [AttendanceController::class, 'destroyHoliday'])->whereNumber('holiday');
        Route::post('leaves', [LeaveController::class, 'store']);
        Route::post('leaves/{id}/{action}', [LeaveController::class, 'decide'])->whereNumber('id')->whereIn('action', ['approve', 'reject', 'cancel']);
        Route::put('setup', [EmployeeController::class, 'updateSetup'])->middleware('can:settings.manage');
    });
    Route::middleware('can:payroll.view')->group(function () {
        Route::get('employees/{employee}/statement', [EmployeeController::class, 'statement'])->whereNumber('employee');
        Route::get('payroll', [PayrollController::class, 'index']);
        Route::get('payroll/{run}', [PayrollController::class, 'show'])->whereNumber('run');
        Route::get('adjustments', [PayrollController::class, 'adjustments']);
        Route::get('advances', [PayrollController::class, 'advances']);
    });
    Route::middleware('can:payroll.manage')->group(function () {
        Route::post('payroll', [PayrollController::class, 'build']);
        Route::post('payroll/{run}/cancel', [PayrollController::class, 'cancel'])->whereNumber('run');
        Route::post('adjustments', [PayrollController::class, 'storeAdjustment']);
        Route::delete('adjustments/{adjustment}', [PayrollController::class, 'destroyAdjustment'])->whereNumber('adjustment');
        Route::post('advances', [PayrollController::class, 'storeAdvance']);
        Route::put('advances/{id}', [PayrollController::class, 'updateAdvance'])->whereNumber('id');
        Route::post('advances/{id}/cancel', [PayrollController::class, 'cancelAdvance'])->whereNumber('id');
    });
    Route::middleware('can:payroll.approve')->group(function () {
        Route::post('payroll/{run}/approve', [PayrollController::class, 'approve'])->whereNumber('run');
        Route::post('payroll/{run}/pay', [PayrollController::class, 'pay'])->whereNumber('run');
        Route::post('payslips/{payslip}/unpay', [PayrollController::class, 'unpay'])->whereNumber('payslip');
    });
});

foreach (['studio', 'staff'] as $panel) {
    Route::middleware("panel:{$panel}")->prefix("{$panel}/me/hr")->group(function () {
        Route::get('/', [MyHrController::class, 'show']);
        Route::get('statement', [MyHrController::class, 'statement']);
        Route::post('punch', [MyHrController::class, 'punch'])->middleware('throttle:20,1');
        Route::post('leaves', [MyHrController::class, 'leave'])->middleware('throttle:20,1');
        Route::delete('leaves/{id}', [MyHrController::class, 'cancelLeave'])->whereNumber('id');
    });
}
