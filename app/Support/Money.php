<?php

namespace App\Support;

/**
 * Prints amounts in Bahraini dinars. The currency name follows the interface language.
 */
final class Money
{
    /**
     * A round amount is printed as 3, an amount with fils as 3.500.
     */
    public static function format(string|int|float|null $amount): string
    {
        $fils = (int) round((float) $amount * 1000);

        return __('app.money', ['amount' => number_format($fils / 1000, $fils % 1000 === 0 ? 0 : 3)]);
    }
}
