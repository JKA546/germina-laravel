<?php

use App\Models\Alert;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

/**
 * Laravel 12 Application Bootstrap (bootstrap/app.php)
 * -------------------------------------------------------------------------
 * Replaces the legacy `app/Http/Kernel.php` and `app/Console/Kernel.php`
 * files from Laravel 10. All routing, middleware, exception handling, and
 * optional task schedules are configured fluently here.
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API routes in routes/api.php are stateless by default in Laravel 12
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Alternative place to register the daily SQLite alert cleanup job
        $schedule->call(function () {
            Alert::where('acknowledged', true)
                ->where('triggered_at', '<', now()->subDays(30))
                ->delete();
        })->daily()->name('germina-alert-cleanup');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();