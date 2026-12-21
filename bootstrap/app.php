<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\CommercantMiddleware;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\LoadSiteConfiguration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'commercant' => CommercantMiddleware::class,
        ]);

        $middleware->web(append: [
            LoadSiteConfiguration::class,
            EnsureActiveAccount::class,
        ]);

        // Autoriser Stripe à envoyer ses confirmations sans jeton CSRF
        $middleware->validateCsrfTokens(except: [
            'stripe/webhook',
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
