<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;

class LocaleController extends Controller
{
    private const REMEMBER_MINUTES = 60 * 24 * 365;

    public function switch(string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, config('t3al.locales'), true), 404);

        return Redirect::back(fallback: route('home'))
            ->withCookie(cookie(SetLocale::COOKIE, $locale, self::REMEMBER_MINUTES));
    }
}
