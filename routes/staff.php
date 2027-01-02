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


// Assisted onboarding: existing customer approval, KYC and savings approval remain separate.
Route::middleware(['web', 'auth', 'verified', 'is_active', 'force_password_change',
    \App\Http\Middleware\EnsureAdministrativeAreaAccess::class, 'permission:customers.onboard'])
    ->prefix('admin/onboarding')->name('admin.onboarding.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'create'])->middleware('password.confirm')->name('create');
        Route::get('/customers/{customer}', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'show'])->middleware('password.confirm')->name('show');
        Route::middleware(['password.confirm', 'throttle:10,1'])->group(function () {
            Route::post('/', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'store'])->name('store');
            Route::post('/customers/{customer}/invite', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'invite'])->name('invite');
            Route::post('/customers/{customer}/plans', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'prepare'])->name('prepare');
            Route::patch('/plans/{draft}/cancel', [\App\Http\Controllers\Admin\CustomerOnboardingController::class, 'cancel'])->name('cancel');
        });
    });

Route::middleware(['web', 'auth', 'verified', 'role:customer', 'is_active',
    'force_password_change', 'customer.profile.completed'])
    ->prefix('account/prepared-savings')->name('customer.onboarding.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Customer\AssistedEnrollmentController::class, 'index'])->name('index');
        Route::get('/{draft}', [\App\Http\Controllers\Customer\AssistedEnrollmentController::class, 'show'])->name('show');
        Route::post('/{draft}/accept', [\App\Http\Controllers\Customer\AssistedEnrollmentController::class, 'accept'])
            ->middleware(['customer.eligible', 'throttle:10,1'])->block(10, 10)->name('accept');
        Route::patch('/{draft}/decline', [\App\Http\Controllers\Customer\AssistedEnrollmentController::class, 'decline'])
            ->middleware('throttle:10,1')->name('decline');
    });


// Assisted KYC uses the normal private document store and review queue.
Route::middleware(['web', 'auth', 'verified', 'is_active', 'force_password_change',
    \App\Http\Middleware\EnsureAdministrativeAreaAccess::class,
    'permission:customers.onboard', 'permission:kyc.submit-assisted', 'password.confirm'])
    ->prefix('admin/onboarding/customers/{customer}/kyc')->name('admin.onboarding.kyc.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AssistedKycController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Admin\AssistedKycController::class, 'store'])
            ->middleware('throttle:5,60')->name('store');
    });

// Manual SMS reminders only; no scheduled sends or financial posting.
Route::middleware(['web', 'auth', 'verified', 'is_active', 'force_password_change',
    \App\Http\Middleware\EnsureAdministrativeAreaAccess::class, 'permission:savings-reminders.send', 'password.confirm'])
    ->prefix('admin/savings-reminders')->name('admin.savings-reminders.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\SavingsReminderController::class, 'index'])->name('index');
        Route::get('/batches/{batch}', [\App\Http\Controllers\Admin\SavingsReminderController::class, 'show'])->name('show');
        Route::post('/preview', [\App\Http\Controllers\Admin\SavingsReminderController::class, 'preview'])->middleware('throttle:20,1')->name('preview');
        Route::post('/batches/{batch}/send', [\App\Http\Controllers\Admin\SavingsReminderController::class, 'send'])->middleware('throttle:20,1')->name('send');
        Route::post('/customers/{customer}/confirm-phone', [\App\Http\Controllers\Admin\SavingsReminderController::class, 'confirmPhone'])->middleware('throttle:20,1')->name('confirm-phone');
    });
