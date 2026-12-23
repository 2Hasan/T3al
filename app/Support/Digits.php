<?php

namespace App\Support;

/**
 * An Arabic keyboard types ٣٦ and a Persian or Urdu one ۳۶. Both are the number 36.
 */
final class Digits
{
    private const LATIN = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function latin(string $text): string
    {
        return strtr($text, self::LATIN);
    }

    /**
     * Only the digits of a phone number, without spaces, dashes or a plus sign.
     */
    public static function only(string $text): string
    {
        return preg_replace('/\D+/', '', self::latin($text));
    }
}
