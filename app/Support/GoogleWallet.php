<?php

namespace App\Support;

use App\Exceptions\WalletFileRefused;
use App\Models\LoyaltyProgram;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Exceptions\GoogleWalletRequestFailed;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Spatie\LaravelMobilePass\Support\Google\GoogleCredentials;
use Spatie\LaravelMobilePass\Support\Google\GoogleWalletClient;
use Throwable;

final class GoogleWallet
{
    /** Where the wallet package keeps the pass that Google gives for an hour. */
    private const TOKEN_CACHE_KEY = 'mobile-pass.google.access-token';

    public static function isConfigured(): bool
    {
        return filled(config('mobile-pass.google.issuer_id'))
            && (filled(config('mobile-pass.google.service_account_key'))
                || filled(config('mobile-pass.google.service_account_key_path')));
    }

    /**
     * Whether customers see the button. Cards that are already on phones do not depend on it.
     */
    public static function isOffered(): bool
    {
        return self::isConfigured() && config('services.google_wallet.offered');
    }

    /**
     * Saves the issuer account, and the key file of the service account that works for it. The file
     * may be left out to keep the key in use.
     *
     * @throws WalletFileRefused
     */
    public static function connect(string $issuerId, ?string $keyFile = null): void
    {
        $previousIssuer = config('mobile-pass.google.issuer_id');
        $key = self::read($keyFile ?? json_encode(GoogleCredentials::key()));
        $isSameAccount = $previousIssuer === $issuerId && self::serviceEmail() === $key['client_email'];

        // Google keeps the cards of each account apart, so cards of the previous one cannot be reached.
        if (filled($previousIssuer) && $previousIssuer !== $issuerId) {
            MobilePass::query()->where('platform', Platform::Google)->whereNull('expired_at')->toBase()->update(['expired_at' => now()]);
            LoyaltyProgram::query()->toBase()->update(['google_class_synced_at' => null]);
        }

        Cache::forget(self::TOKEN_CACHE_KEY);

        WalletSettings::saveGoogle([
            'issuer_id' => $issuerId,
            'service_account_key' => json_encode($key),
            // Another account has to be invited and checked before customers see the button.
            ...($isSameAccount ? [] : ['offered' => false, 'connected_at' => null]),
        ]);
    }

    /**
     * The address that has to be invited to the issuer account.
     */
    public static function serviceEmail(): ?string
    {
        try {
            return self::isConfigured() ? GoogleCredentials::clientEmail() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Asks Google for the cards of the issuer account. Returns what is still missing, or null when
     * everything works.
     *
     * @return array{title: string, advice: string, answer: string}|null
     */
    public static function problem(): ?array
    {
        if (! SiteAddress::isSecure()) {
            return WalletSettings::problem('no_https', (string) config('app.url'));
        }

        Cache::forget(self::TOKEN_CACHE_KEY);

        try {
            app(GoogleWalletClient::class)->listClasses('loyaltyClass');
        } catch (RequestException $exception) {
            return self::explain($exception->response->status(), $exception->response->body(), 'google_wrong_key');
        } catch (GoogleWalletRequestFailed $exception) {
            $isSwitchedOff = str_contains($exception->body, 'SERVICE_DISABLED') || str_contains($exception->body, 'has not been used');

            return self::explain(
                $exception->status,
                data_get(json_decode($exception->body, true), 'error.message'),
                $isSwitchedOff ? 'google_service_off' : 'google_no_access',
            );
        } catch (Throwable $exception) {
            return WalletSettings::problem('no_connection', $exception->getMessage(), ['service' => 'Google', 'host' => 'walletobjects.googleapis.com']);
        }

        return null;
    }

    /**
     * @return array{title: string, advice: string, answer: string}
     */
    private static function explain(int $status, ?string $answer, string $problem): array
    {
        return WalletSettings::problem(
            $status >= 500 || $status === 429 ? 'busy' : $problem,
            $status.' '.$answer,
            ['service' => 'Google'],
        );
    }

    /**
     * Keeps only the parts of the key file that are needed to talk to Google.
     *
     * @return array{type: string, client_email: string, private_key: string}
     *
     * @throws WalletFileRefused
     */
    private static function read(string $file): array
    {
        $key = json_decode($file, true);

        $isServiceAccount = is_array($key)
            && ($key['type'] ?? null) === 'service_account'
            && is_string($key['client_email'] ?? null)
            && is_string($key['private_key'] ?? null)
            && @openssl_pkey_get_private($key['private_key']) !== false;

        return $isServiceAccount
            ? ['type' => 'service_account', 'client_email' => $key['client_email'], 'private_key' => $key['private_key']]
            : throw new WalletFileRefused('not_google_key');
    }
}
