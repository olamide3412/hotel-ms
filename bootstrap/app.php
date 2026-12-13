<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ClientMiddleware;
use App\Http\Middleware\EnsureActiveHotelSelected;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireHotelFeature;
use App\Http\Middleware\RequirePermissionMiddleware;
use App\Http\Middleware\RequireRoleMiddleware;
use App\Http\Middleware\SuperAdminMiddleware;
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
        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsureActiveHotelSelected::class,
        ]);
        $middleware->alias([
            'super_admin' => SuperAdminMiddleware::class,
            'admin' => AdminMiddleware::class,
            'client' => ClientMiddleware::class,
            'role' => RequireRoleMiddleware::class,
            'permission' => RequirePermissionMiddleware::class,
            'feature' => RequireHotelFeature::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'flw-webhook',
            'paystack/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
