<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;


use App\Http\Controllers\Consumer\OnboardingController;
use App\Http\Controllers\Customer\DashboardController;
use App\Http\Controllers\Customer\KycController;

use App\Http\Controllers\Customer\NotificationController;
use App\Http\Controllers\Customer\SavingsChallengeController;
use App\Http\Controllers\Customer\SavingsEnrollmentController;
use App\Http\Controllers\Customer\PaymentController;
use App\Http\Controllers\Customer\PaymentReceiptController;
use App\Http\Controllers\Customer\SavingsStatementController;
use App\Http\Controllers\ReceiptVerificationController;
use App\Http\Controllers\Customer\ProfileController;
use App\Http\Controllers\Customer\ProfileCorrectionController;
use App\Http\Controllers\Customer\NextOfKinController;
use App\Http\Controllers\Customer\BeneficiaryController;
use App\Http\Controllers\Customer\PayoutAccountController;
use App\Http\Controllers\Customer\DocumentController;
use App\Http\Controllers\Customer\SecurityController;
use App\Http\Controllers\Customer\CommunicationPreferenceController;
use App\Http\Controllers\Customer\SupportTicketController;
use App\Http\Controllers\Customer\PayoutRequestController;


Route::get('/', function () {
    return view('welcome');
});



Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('/onboarding/profile', [OnboardingController::class, 'create'])
        ->name('onboarding.profile');

    Route::post('/onboarding/profile', [OnboardingController::class, 'store'])
        ->name('onboarding.profile.store');

});




Route::get('/dashboard', function () {
    $user = auth()->user();

    if (\App\Support\StaffAccess::isStaff($user)) {
        return redirect()->route('staff.home');
    }

    if ($user->hasRole('admin')) {
        return redirect()->route('admin.dashboard');
    }

    // if (
    // auth()->user()->hasAnyRole([
    //     'support_officer',
    //     'support_manager',
    //     ])
    //     && auth()->user()->can('support.tickets.view')
    // ) {
    //     return redirect()->route('admin.support.index');
    // }

    return app()->call([
        app(\App\Http\Controllers\Customer\DashboardController::class),
        'index',
    ]);
})->middleware([
    'auth',
    'customer.profile.completed',
])->name('dashboard');






// Route::middleware([
//   'auth',
//   'verified',
//   'role:customer',
//   'is_active',
//   'force_password_change',
//   'customer.profile.completed',
// ])->group(function () {
//
//     Route::get('/notifications', [
//         NotificationController::class,
//         'index',
//     ])->name('customer.notifications.index');
//
//     Route::patch('/notifications/read-all', [
//         NotificationController::class,
//         'markAllAsRead',
//     ])->name('customer.notifications.read-all');
//
//     Route::patch('/notifications/{notification}/read', [
//         NotificationController::class,
//         'markAsRead',
//     ])->name('customer.notifications.read');
//
// });


////////////////////////////////////////// NOTIFICATION //////////////////////////
Route::middleware([
    'auth',
    'verified',
    'role:customer',
    'is_active',
    'force_password_change',
    'customer.profile.completed',
])->group(function () {

    Route::get('/notifications', [
        NotificationController::class,
        'index',
    ])->name('customer.notifications.index');

    Route::patch('/notifications/read-all', [
        NotificationController::class,
        'markAllAsRead',
    ])
        ->middleware('throttle:20,1')
        ->name('customer.notifications.read-all');

    Route::patch('/notifications/{notification}/read', [
        NotificationController::class,
        'markAsRead',
    ])
        ->middleware('throttle:60,1')
        ->name('customer.notifications.read');
});




////////////////////////////////////////// ACCOUNT SERVICES //////////////////////////
Route::middleware([
    'auth',
    'verified',
    'role:customer',
    'force_password_change',
    'is_active',
    //'auth.session',
    'customer.profile.completed',
])
->prefix('account')
  ->name('customer.')
    ->group(function () {


    // Route::get('/verification', [KycController::class, 'show'])
    //     ->name('kyc.show');
    //
    // Route::post('/verification', [KycController::class, 'store'])
    //     ->middleware('throttle:5,60')
    //     ->name('kyc.store');


    /*
    |--------------------------------------------------------------------------
    | Customer Account Overview
    |--------------------------------------------------------------------------
    */

    Route::get('/', [
      ProfileController::class,
      'index',
      ])->name('account.index');


    /*
    |--------------------------------------------------------------------------
    | Personal Information
    |--------------------------------------------------------------------------
    */

    Route::get('/profile', [
      ProfileController::class,
      'show',
      ])->name('profile.show');

    Route::patch('/profile', [
      ProfileController::class,
      'update',
      ])
      ->middleware([
         //'customer.eligible',
         'password.confirm',
         'throttle:10,1',
      ])
      ->name('profile.update');


    /*
    |--------------------------------------------------------------------------
    | Existing Identity Verification
    |--------------------------------------------------------------------------
    */

    Route::get('/verification', [
      KycController::class,
      'show',
      ])->name('kyc.show');

    Route::post('/verification', [
      KycController::class,
      'store',
      ])
      ->middleware('throttle:5,60')
      ->name('kyc.store');


    /*
    |--------------------------------------------------------------------------
    | Correction
    |--------------------------------------------------------------------------
    */


    Route::get('/corrections', [
      ProfileCorrectionController::class,
      'index',
      ])->name('corrections.index');

    Route::get('/corrections/create', [
      ProfileCorrectionController::class,
      'create',
      ])->name('corrections.create');

    Route::post('/corrections', [
      ProfileCorrectionController::class,
      'store',
      ])
      ->middleware([
          'password.confirm',
          'throttle:5,60',
      ])
      ->name('corrections.store');


    /*
    |--------------------------------------------------------------------------
    | Next of Kin & Beneficiary
    |--------------------------------------------------------------------------
    */

    Route::get('/next-of-kin', [
      NextOfKinController::class,
      'edit',
      ])->name('next-of-kin.edit');

    Route::patch('/next-of-kin', [
      NextOfKinController::class,
      'update',
      ])
      ->middleware([
        'password.confirm',
        'throttle:5,1',
      ])
      ->name('next-of-kin.update');


    Route::get('/beneficiaries', [
        BeneficiaryController::class,
        'index',
      ])->name('beneficiaries.index');


    Route::middleware('customer.eligible')
      ->group(function () {

          Route::get('/beneficiaries/create', [
              BeneficiaryController::class,
              'create',
          ])->name('beneficiaries.create');

          Route::post('/beneficiaries', [
              BeneficiaryController::class,
              'store',
          ])
              ->middleware([
                  'password.confirm',
                  'throttle:5,1',
              ])
              ->name('beneficiaries.store');

          Route::post('/beneficiaries/revoke', [
              BeneficiaryController::class,
              'revoke',
          ])
              ->middleware([
                  'password.confirm',
                  'throttle:5,1',
              ])
              ->name('beneficiaries.revoke');
    });


    Route::get('/beneficiaries/{nomination}', [
      BeneficiaryController::class,
      'show',
    ])->name('beneficiaries.show');


    /*
    |--------------------------------------------------------------------------
    | Payout Account
    |--------------------------------------------------------------------------
    */


    Route::prefix('payout-accounts')
      ->name('payout-accounts.')
      ->group(function () {

      Route::get('/', [
          PayoutAccountController::class,
          'index',
      ])->name('index');

      Route::middleware([
          'customer.eligible',
          'password.confirm',
      ])->group(function () {

          Route::get('/create', [
              PayoutAccountController::class,
              'create',
          ])->name('create');

          Route::post('/', [
              PayoutAccountController::class,
              'store',
          ])
              ->middleware('throttle:5,1')
              ->name('store');

          Route::patch('/{account}/default', [
              PayoutAccountController::class,
              'setDefault',
          ])
              ->middleware('throttle:5,1')
              ->name('default');
      });

      Route::patch('/{account}/deactivate', [
          PayoutAccountController::class,
          'deactivate',
      ])
          ->middleware([
              'password.confirm',
              'throttle:5,1',
          ])
          ->name('deactivate');
    });

    /*
    |--------------------------------------------------------------------------
    | Document
    |--------------------------------------------------------------------------
    */

    Route::prefix('documents')
      ->name('documents.')
      ->group(function () {

          Route::get('/', [
              DocumentController::class,
              'index',
          ])->name('index');

          Route::get('/agreements/{acceptance}', [
              DocumentController::class,
              'showAgreement',
          ])->name('agreements.show');

          Route::get('/agreements/{acceptance}/download', [
              DocumentController::class,
              'downloadAgreement',
          ])
              ->middleware('throttle:20,1')
              ->name('agreements.download');
    });


    /*
    |--------------------------------------------------------------------------
    | Acount Security
    |--------------------------------------------------------------------------
    */


    Route::prefix('security')
      ->name('security.')
      ->group(function () {

          Route::get('/', [
              SecurityController::class,
              'index',
          ])->name('index');

          Route::get('/two-factor', [
              SecurityController::class,
              'twoFactor',
          ])
              ->middleware('password.confirm')
              ->name('two-factor');

          Route::delete('/sessions', [
              SecurityController::class,
              'revokeOtherSessions',
          ])
            ->middleware('throttle:5,1')
            ->name('sessions.destroy');
    });


    /*
    |--------------------------------------------------------------------------
    | Communication
    |--------------------------------------------------------------------------
    */

    Route::prefix('communication')
      ->name('communication.')
      ->group(function () {

          Route::get('/', [
              CommunicationPreferenceController::class,
              'index',
          ])->name('index');

          Route::patch('/', [
              CommunicationPreferenceController::class,
              'update',
          ])
              ->middleware('throttle:10,1')
              ->name('update');
    });


    /*
    |--------------------------------------------------------------------------
    | Payout
    |--------------------------------------------------------------------------
    */


    Route::prefix('payouts')
        ->name('payouts.')
        ->group(function () {

            Route::get(
                '/',
                [PayoutRequestController::class, 'index']
            )->name('index');

            Route::middleware([
                'customer.eligible',
                'password.confirm',
            ])->group(function () {

                Route::get(
                    '/challenge/{challenge}/create',
                    [PayoutRequestController::class, 'create']
                )->name('create');

                Route::post(
                    '/challenge/{challenge}/preview',
                    [PayoutRequestController::class, 'preview']
                )
                    ->middleware('throttle:10,1')
                    ->block(10, 10)
                    ->name('preview');

                Route::post(
                    '/challenge/{challenge}',
                    [PayoutRequestController::class, 'store']
                )
                    ->middleware('throttle:5,1')
                    ->block(15, 15)
                    ->name('store');
            });

            Route::get(
                '/{payout}',
                [PayoutRequestController::class, 'show']
            )->name('show');

            Route::patch(
                '/{payout}/cancel',
                [PayoutRequestController::class, 'cancel']
            )
                ->middleware([
                    'password.confirm',
                    'throttle:5,1',
                ])
                ->name('cancel');
        });



});



////////////////////////////////////////// CUSTOMER SERVICE //////////////////////////

Route::middleware([
    'auth',
    'role:customer',
])
->prefix('account/support')
->name('customer.support.')
->group(function () {

    Route::get('/', [
        SupportTicketController::class,
        'index',
    ])->name('index');

    Route::get('/create', [
        SupportTicketController::class,
        'create',
    ])->name('create');

    Route::post('/', [
        SupportTicketController::class,
        'store',
    ])
        ->middleware('throttle:5,60')
        ->name('store');

    Route::get('/{ticket}', [
        SupportTicketController::class,
        'show',
    ])->name('show');

    Route::post('/{ticket}/reply', [
        SupportTicketController::class,
        'reply',
    ])
        ->middleware('throttle:15,1')
        ->name('reply');

    Route::patch('/{ticket}/close', [
        SupportTicketController::class,
        'close',
    ])->name('close');

    Route::get('/{ticket}/attachments/{attachment}', [
        SupportTicketController::class,
        'download',
    ])
        ->middleware('throttle:30,1')
        ->name('attachments.download');
});



////////////////////////////////////////// SAVING CHALLANGES & PAYMENT //////////////////////////

Route::middleware([
    'auth',
    'verified',
    'is_active',
    'role:customer',
    'force_password_change',
    'customer.profile.completed',
])
->group(function () {

    Route::get('/savings-challenges', [
        SavingsChallengeController::class, 'index'
    ])->name('customer.savings-products.index');

    Route::get('/my-savings', [
        SavingsChallengeController::class, 'mySavings'
    ])->name('customer.savings.index');

    Route::get('/my-savings/{challenge}', [
        SavingsChallengeController::class, 'show'
    ])->name('customer.savings.show');

    Route::get('/payments', [
      PaymentController::class, 'index'
    ])->name('customer.payments.index');

    Route::get('/receipts/{receipt}', [
        PaymentReceiptController::class,
        'show',
    ])->name('customer.receipts.show');

    Route::get('/receipts/{receipt}/download', [
        PaymentReceiptController::class,
        'download',
    ])->name('customer.receipts.download');

    Route::get('/savings/{challenge}/statement', [
        SavingsStatementController::class,
        'index',
    ])->name('customer.statements.show');

    Route::get('/savings/{challenge}/statement/download', [
        SavingsStatementController::class,
        'download',
    ])->name('customer.statements.download');



});



Route::middleware([
    'auth',
    'verified',
    'role:customer',
    'customer.profile.completed',
    'customer.eligible',
])->group(function () {



    // Route::post('/savings-challenges/{product}', [
    //     SavingsChallengeController::class, 'store'
    // ])->middleware('throttle:10,1')
    //   ->name('customer.savings.store');


      Route::get('/savings-challenges/{product}/create', [
          SavingsChallengeController::class,
          'create',
      ])->name('customer.savings.create');


      Route::post('/savings-challenges/{product}/preview', [
          SavingsEnrollmentController::class,
          'preview',
      ])
          ->middleware('throttle:20,1')
          ->block(10, 10)
          ->name('customer.savings.preview');


      Route::post('/savings-challenges/{product}/confirm', [
          SavingsEnrollmentController::class,
          'confirm',
      ])
          ->middleware('throttle:10,1')
          ->block(10, 10)
          ->name('customer.savings.confirm');


      Route::get('/my-savings/{challenge}/pay', [
          PaymentController::class, 'create'
      ])->name('customer.payments.create');

      Route::post('/my-savings/{challenge}/pay', [
          PaymentController::class, 'store'
      ])
      //->middleware('throttle:5,1')
        ->name('customer.payments.store');


});


Route::get('/home', function () {
    return "home";
})->name('home');


Route::get('/verify-receipt/{number}', [
    ReceiptVerificationController::class,
    'show',
])
    ->middleware('throttle:10,1')
    ->name('receipts.verify');



// Route::get('/profile/2fa', function () {
//     return view('user.2fa');
// })->name('user.2fa')->middleware(['auth', 'verified']);

////////////////////////////////////////////////// 2FA ////////////////////////////////////////////////////////////////

Route::get('/profile/2fa', function () {

    abort_unless(
        auth()->user()->hasRole('customer'),
        403
    );

    return redirect()
        ->route('customer.security.two-factor');

})
    ->name('user.2fa')
    ->middleware(['auth', 'verified']);


////////////////////////////////////////////////// EMAIL VERIFICATION START ////////////////////////////////////////////////////////////////

Route::post('/email/verify-code', function (Request $request) {
    $request->validate(['code' => 'required|string|size:6']);
    $user = Auth::user();

    if (
        blank($user->verification_code)
        || !$user->code_expires_at
        || now()->greaterThanOrEqualTo(
            $user->code_expires_at
        )
        || !hash_equals(
            (string) $user->verification_code,
            (string) $request->input('code')
        )
    ) {
        return back()->withErrors([
            'code' => 'Invalid or expired code.',
        ]);
    }

    $user->markEmailAsVerified();
    $user->forceFill([
        'verification_code' => null,
        'code_expires_at' => null
    ])->save();

    // Fire the default Laravel Verified event if you use event listeners for onboarding/analytics
    event(new \Illuminate\Auth\Events\Verified($user));

    // Option A: If role-based redirect is preferred (Consumer vs Admin vs Default)
    if ($user->hasRole('consumer')) {
        return redirect()->intended(route('dashboard', absolute: false))
            ->with('success', 'Your email has been verified!');
    }

    // Option B: Standard intended redirect with default fallback
    return redirect()->intended(route('dashboard', absolute: false))
        ->with('success', 'Your email has been verified!');

})->middleware(['auth', 'throttle:verification-attempts'])->name('verification.verify-code');



// Override Fortify's resend to use our limiter
Route::post('/email/verification-notification', function (Request $request) {
    $request->user()->sendEmailVerificationNotification();
    return back()->with('status', 'verification-link-sent');
})->middleware(['auth', 'throttle:resend-verification'])->name('verification.send');

Route::get('/email/verify', function () {
    return view('auth.verify-email');
})->middleware('auth')->name('verification.notice');

////////////////////////////////////////////////// EMAIL VERIFICATION END ////////////////////////////////////////////////////////////////
