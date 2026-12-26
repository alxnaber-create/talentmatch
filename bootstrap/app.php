<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureTalentMatchAdmin;
use App\Http\Middleware\EnsureVerifiedCompany;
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
        $middleware->alias([
            'tm.admin' => EnsureTalentMatchAdmin::class,
            'account.active' => EnsureActiveAccount::class,
            'company.verified' => EnsureVerifiedCompany::class,
        ]);
    })
    ->withMiddleware(function (Middleware $middleware): void {\n        $middleware->validateCsrfTokens(except: ['stripe/webhook']);\n    })\n    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
