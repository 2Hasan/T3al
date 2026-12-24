<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
        // Phones and Google call the wallet addresses, so they get a short answer instead of a page.
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('passkit/*') || $request->expectsJson());
        // The same error over and over must not fill the server's disk.
        $exceptions->throttle(fn (Throwable $error): Limit => Limit::perHour(30)->by(
            implode('|', [$error::class, $error->getFile(), $error->getLine(), request()->route()?->uri()]),
        ));
    })->create();
