<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A customer's birthday is a day and a month. Nobody is asked for the year, because nothing
 * here needs it. The date is kept in the year 2000, which has a 29 February.
 */
final class Birthday
{
    private const YEAR = 2000;

    public static function exists(int $day, int $month): bool
    {
        return checkdate($month, $day, self::YEAR);
    }

    /**
     * The date to store for a chosen day and month, or null when nothing was chosen.
     */
    public static function date(mixed $day, mixed $month): ?string
    {
        return self::exists((int) $day, (int) $month)
            ? Carbon::create(self::YEAR, (int) $month, (int) $day)->toDateString()
            : null;
    }

    /**
     * Someone born on 29 February celebrates a day earlier in the years without one.
     */
    public static function isOn(CarbonInterface $birthday, CarbonInterface $today): bool
    {
        $birthdayThisYear = $birthday->format('m-d') === '02-29' && ! $today->isLeapYear()
            ? '02-28'
            : $birthday->format('m-d');

        return $birthdayThisYear === $today->format('m-d');
    }

    public static function label(?CarbonInterface $birthday): ?string
    {
        return $birthday?->locale(app()->getLocale())->isoFormat('D MMMM');
    }

    /**
     * People here say a month by its number as often as by its name.
     *
     * @return array<int, string>
     */
    public static function months(): array
    {
        return collect(range(1, 12))
            ->mapWithKeys(fn (int $month): array => [
                $month => $month.' - '.Carbon::create(self::YEAR, $month)->locale(app()->getLocale())->isoFormat('MMMM'),
            ])
            ->all();
    }
}
