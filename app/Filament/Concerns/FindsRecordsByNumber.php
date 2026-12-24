<?php

namespace App\Filament\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * For a resource whose pages carry the record's number in their address. The database refuses to
 * look for "abc" or a number larger than it can hold, so such a page is missing instead of broken.
 */
trait FindsRecordsByNumber
{
    private const LONGEST_NUMBER = 18;

    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        $number = (string) $key;

        if (! ctype_digit($number) || strlen($number) > self::LONGEST_NUMBER) {
            return null;
        }

        return parent::resolveRecordRouteBinding($key, $modifyQuery);
    }
}
