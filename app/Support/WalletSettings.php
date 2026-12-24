<?php

namespace App\Support;

use App\Models\AppSetting;
use Throwable;

/**
 * The Apple and Google accounts saved in the admin panel, applied to the config of the wallet
 * package. Where nothing is saved, the values of the server's .env stay.
 */
final class WalletSettings
{
    /**
     * @return array<string, mixed>
     */
    public static function apple(): array
    {
        return AppSetting::read(AppSetting::APPLE_WALLET);
    }

    /**
     * @return array<string, mixed>
     */
    public static function google(): array
    {
        return AppSetting::read(AppSetting::GOOGLE_WALLET);
    }

    /**
     * Changes these values and keeps the others.
     *
     * @param  array<string, mixed>  $values
     */
    public static function saveApple(array $values): void
    {
        AppSetting::store(AppSetting::APPLE_WALLET, [...self::apple(), ...$values]);
        self::apply();
    }

    /**
     * Changes these values and keeps the others.
     *
     * @param  array<string, mixed>  $values
     */
    public static function saveGoogle(array $values): void
    {
        AppSetting::store(AppSetting::GOOGLE_WALLET, [...self::google(), ...$values]);
        self::apply();
    }

    /**
     * What stops a wallet from working and what to do about it, with the answer that shows it.
     *
     * @param  string  $text  the end of a "wallet_" text, which has a "_help" text beside it
     * @param  array<string, string>  $names
     * @return array{title: string, advice: string, answer: string}
     */
    public static function problem(string $text, string $answer, array $names = []): array
    {
        return [
            'title' => __('app.wallet_'.$text, $names),
            'advice' => __('app.wallet_'.$text.'_help', $names),
            'answer' => trim($answer),
        ];
    }

    public static function apply(): void
    {
        try {
            $apple = self::apple();
            $google = self::google();
        } catch (Throwable) {
            // The table does not exist before the first migration.
            return;
        }

        if (filled($apple['certificate'] ?? null)) {
            config([
                'mobile-pass.apple.type_identifier' => $apple['type_identifier'],
                'mobile-pass.apple.team_identifier' => $apple['team_identifier'],
                'mobile-pass.apple.certificate' => $apple['certificate'],
                'mobile-pass.apple.certificate_password' => $apple['certificate_password'],
                'mobile-pass.apple.webservice.secret' => $apple['webservice_secret'],
                'services.apple_wallet.expires_at' => $apple['expires_at'],
            ]);
        }

        if (filled($google['service_account_key'] ?? null)) {
            config([
                'mobile-pass.google.issuer_id' => $google['issuer_id'],
                'mobile-pass.google.service_account_key' => $google['service_account_key'],
            ]);
        }

        config([
            'services.apple_wallet.offered' => $apple['offered'] ?? true,
            'services.google_wallet.offered' => $google['offered'] ?? true,
        ]);
    }
}
