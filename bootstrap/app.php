<?php

use App\Console\Commands\CreateSuperAdmin;
use App\Http\Middleware\JournalAuditMiddleware;
use App\Http\Middleware\ParentMiddleware;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Http\Middleware\RequireVerifiedTelephone;
use App\Http\Middleware\SuperAdminMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        CreateSuperAdmin::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\LimitRequestSize::class);
        $middleware->append(\App\Http\Middleware\ForceHttps::class);

        $middleware->alias([
            'superadmin' => SuperAdminMiddleware::class,
            'parent' => ParentMiddleware::class,
            'email.verified' => RequireVerifiedEmail::class,
            'telephone.verified' => RequireVerifiedTelephone::class,
            'audit' => JournalAuditMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
