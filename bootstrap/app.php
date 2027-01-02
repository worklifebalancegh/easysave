<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\UserIsActive;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\EnsureCustomerProfileIsComplete;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
          require base_path('routes/admin.php');
          require base_path('routes/staff.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
        // $middleware->trustProxies(at: '*'); // [1]

        $middleware->web(append: [\App\Http\Middleware\EnsureStaffSession::class]);

        $middleware->alias([
          'is_active' => UserIsActive::class,
          'customer.profile.completed' => EnsureCustomerProfileIsComplete::class,
          'force_password_change' => ForcePasswordChange::class,
          'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
          'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
          'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
          'customer.eligible' => \App\Http\Middleware\EnsureCustomerIsEligible::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
      
      $exceptions->dontFlash([
            'ghana_card_number',
            'ghana_card_front',
            'ghana_card_back',
            'kyc_authorization',
            'account_identifier',
            'account_holder_name',
            'branch_name',
            'evidence_reference',
            'notes',
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

    })->create();
