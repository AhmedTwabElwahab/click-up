<?php

use App\Http\Middleware\EnsureMaintenanceAccess;
use App\Http\Middleware\EnsureWorkspaceAccess;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'workspace' => EnsureWorkspaceAccess::class,
            'maintenance.access' => EnsureMaintenanceAccess::class,
        ]);

        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsureWorkspaceAccess::class,
        );
        $middleware->prependToPriorityList(
            EnsureWorkspaceAccess::class,
            EnsureMaintenanceAccess::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
