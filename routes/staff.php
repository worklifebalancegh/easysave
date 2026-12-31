<?php

use App\Http\Controllers\Admin\StaffController;
use App\Http\Middleware\EnsureStaffOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['web','auth','verified','is_active','force_password_change'])
    ->get('/staff/workspace',[StaffController::class,'home'])->name('staff.home');

Route::middleware(['web','auth','verified','is_active','force_password_change',EnsureStaffOwner::class])
    ->prefix('admin/staff')->name('admin.staff.')->group(function () {
        Route::get('/',[StaffController::class,'index'])->name('index');
        Route::get('/create',[StaffController::class,'create'])->middleware('password.confirm')->name('create');
        Route::get('/{staff}/edit',[StaffController::class,'edit'])->middleware('password.confirm')->name('edit');
        Route::middleware(['password.confirm','throttle:10,1'])->group(function () {
            Route::post('/',[StaffController::class,'store'])->name('store');
            Route::patch('/{staff}',[StaffController::class,'update'])->name('update');
            Route::patch('/{staff}/status',[StaffController::class,'status'])->name('status');
            Route::post('/{staff}/invite',[StaffController::class,'invite'])->name('invite');
        });
    });

// Record a contribution for a customer; payment posting uses existing approval routes.
Route::middleware(['web', 'auth', 'verified', 'is_active', 'force_password_change',
    \App\Http\Middleware\EnsureAdministrativeAreaAccess::class,
    'permission:payments.view', 'permission:payments.record'])
    ->prefix('admin/payment-recording')->name('admin.payments.record.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\PaymentRecordingController::class, 'index'])->name('index');
        Route::get('/{challenge}', [\App\Http\Controllers\Admin\PaymentRecordingController::class, 'create'])->middleware('password.confirm')->name('create');
        Route::post('/{challenge}', [\App\Http\Controllers\Admin\PaymentRecordingController::class, 'store'])
            ->middleware(['password.confirm', 'throttle:10,1'])->name('store');
    });
