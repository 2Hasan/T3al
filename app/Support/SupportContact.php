<?php

namespace App\Support;

use App\Models\AppSetting;
use Throwable;

/**
 * How shops reach T3al and pay their subscription. The admin fills this in from the
 * panel; the WhatsApp number can also come from the server's .env.
 */
final class SupportContact
{
    /**
     * @return array{whatsapp: ?string, bank_name: ?string, account_name: ?string, iban: ?string, benefit: ?string, instructions: ?string}
     */
    public static function details(): array
    {
        try {
            $saved = AppSetting::read(AppSetting::BILLING);
        } catch (Throwable) {
            $saved = [];
        }

        return [
            'whatsapp' => ($saved['whatsapp'] ?? null) ?: config('t3al.support.whatsapp'),
            'bank_name' => ($saved['bank_name'] ?? null) ?: null,
            'account_name' => ($saved['account_name'] ?? null) ?: null,
            'iban' => ($saved['iban'] ?? null) ?: null,
            'benefit' => ($saved['benefit'] ?? null) ?: null,
            'instructions' => ($saved['instructions'] ?? null) ?: null,
        ];
    }

    public static function whatsappUrl(string $message): ?string
    {
        return self::linkTo(self::details()['whatsapp'], $message);
    }

    /**
     * A WhatsApp link to a number as the admin typed it, or null when there is no number.
     */
    public static function linkTo(?string $number, string $message): ?string
    {
        $number = Digits::only((string) $number);

        if ($number === '') {
            return null;
        }

        // A local eight-digit number needs the country code to work on WhatsApp.
        $number = BahrainPhone::isValid($number) ? BahrainPhone::normalize($number) : $number;

        return self::whatsapp($number, $message);
    }

    public static function whatsapp(string $number, string $message): string
    {
        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }

    public static function hasBankDetails(): bool
    {
        $details = self::details();

        return $details['iban'] !== null || $details['benefit'] !== null;
    }
}
