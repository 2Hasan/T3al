<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the interface language: the visitor's saved choice, otherwise Arabic. The choice is
 * kept in a cookie and not in the session: it survives signing out, and a page that was open
 * in another tab cannot save an old session over it.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::choice($request));

        return $next($request);
    }

    public static function choice(Request $request): string
    {
        $saved = $request->cookie(self::COOKIE);

        return in_array($saved, config('t3al.locales'), true) ? $saved : config('app.locale');
    }
}
