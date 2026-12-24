<?php

namespace App\Http\Middleware;

use App\Support\AppleWallet;
use App\Support\GoogleWallet;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Apple and Google call the wallet addresses to keep saved cards up to date. Until a wallet is set
 * up they do not exist, because an empty secret would let anybody in.
 */
class RequireWallet
{
    public function handle(Request $request, Closure $next): Response
    {
        $isSetUp = match (true) {
            $request->routeIs('mobile-pass.google.*') => GoogleWallet::isConfigured(),
            $request->routeIs('mobile-pass.apple.download') => AppleWallet::isConfigured(),
            default => AppleWallet::isConfigured() && filled(config('mobile-pass.apple.webservice.secret')),
        };

        abort_unless($isSetUp, 404);

        return $next($request);
    }
}
