<?php

use App\Http\Middleware\AddRequestContext;
use App\Http\Middleware\EnsureActiveInternalUser;
use App\Http\Middleware\EnsureLocalEnvironment;
use App\Http\Middleware\EnsureSuperAdministrator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddRequestContext::class);

        $middleware->redirectGuestsTo('/admin/login');
        $middleware->redirectUsersTo('/admin');

        $middleware->alias([
            'internal.active' => EnsureActiveInternalUser::class,
            'local' => EnsureLocalEnvironment::class,
            'superadmin' => EnsureSuperAdministrator::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
