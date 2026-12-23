<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * How long ago something happened, the way a person says it: "now" for the last minute,
 * then "5 minutes ago".
 */
final class TimeAgo
{
    public static function label(CarbonInterface $time): string
    {
        return $time->gt(now()->subMinute())
            ? __('app.now')
            : $time->locale(app()->getLocale())->diffForHumans(short: true);
    }
}
