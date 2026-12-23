<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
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
        $middleware->web(append: [SetLocale::class]);
        // Error pages are drawn before the session starts, so they read the language from the plain cookie.
        $middleware->encryptCookies(except: [SetLocale::COOKIE]);
        // Every response, including the Filament panels, gets the security headers.
        $middleware->append(SecurityHeaders::class);
        // Apple Wallet calls its endpoints from the device itself, with no session or CSRF token. A card page
        // can stay open for days, longer than any session, and its own unguessable code protects it.
        $middleware->preventRequestForgery(except: ['passkit/*', 'c/*/notifications']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
