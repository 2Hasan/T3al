<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\URL;

/**
 * The address of this site, taken from APP_URL. A request only claims which site it is for, so a
 * forged name must never end up in an email or a notification that somebody else opens.
 */
final class SiteAddress
{
    /**
     * Builds the links of a message that leaves the site.
     *
     * @template TLinks
     *
     * @param  Closure(): TLinks  $links
     * @return TLinks
     */
    public static function inMessages(Closure $links): mixed
    {
        URL::useOrigin(config('app.url'));

        try {
            return $links();
        } finally {
            URL::useOrigin(null);
        }
    }

    /**
     * Whether APP_URL is a secure address. Phones and wallets ask no other one for updates.
     */
    public static function isSecure(): bool
    {
        return str_starts_with((string) config('app.url'), 'https://');
    }

    /**
     * Whether APP_URL is the address that people really open.
     */
    public static function isCurrent(): bool
    {
        $saved = parse_url((string) config('app.url'), PHP_URL_HOST);

        return in_array(request()->getHost(), [$saved, config('t3al.domains.admin')], true);
    }
}
