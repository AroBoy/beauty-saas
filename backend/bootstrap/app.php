<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\TenantMiddleware;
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
        // Apply the salon scope before resolving models from URL parameters.
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, TenantMiddleware::class);
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'tenant' => TenantMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
