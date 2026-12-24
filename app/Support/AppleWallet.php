<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Builders\Apple\ApplePassBuilder;
use Throwable;

final class AppleWallet
{
    /** Apple's certificates last about a year, and a new one needs a visit to Apple's site. */
    private const RENEW_DAYS_BEFORE = 30;

    /**
     * Apple passes can only be downloaded once they can be signed with the Pass Type ID certificate.
     */
    public static function isConfigured(): bool
    {
        return filled(config('mobile-pass.apple.type_identifier'))
            && filled(config('mobile-pass.apple.team_identifier'))
            && (filled(config('mobile-pass.apple.certificate'))
                || filled(config('mobile-pass.apple.certificate_path')))
            && ! self::hasExpired();
    }

    /**
     * Whether customers see the button. Cards that are already on phones do not depend on it.
     */
    public static function isOffered(): bool
    {
        return self::isConfigured() && config('services.apple_wallet.offered');
    }

    /**
     * The last day of the certificate, or null when it comes from the server's .env.
     */
    public static function expiresAt(): ?Carbon
    {
        $expiresAt = config('services.apple_wallet.expires_at');

        return $expiresAt === null ? null : Carbon::createFromTimestamp($expiresAt, config('t3al.timezone'));
    }

    /**
     * The last day as people read it, such as "23 December 2027".
     */
    public static function expiresOn(): ?string
    {
        return self::expiresAt()?->locale(app()->getLocale())->isoFormat('D MMMM YYYY');
    }

    public static function hasExpired(): bool
    {
        return self::expiresAt()?->isPast() ?? false;
    }

    public static function needsRenewal(): bool
    {
        return self::expiresAt()?->subDays(self::RENEW_DAYS_BEFORE)->isPast() ?? false;
    }

    /**
     * Asks Apple whether it accepts the certificate, by sending an update to a phone that does not
     * exist. Returns what is wrong, or null when updates will arrive.
     *
     * @return array{title: string, advice: string, answer: string}|null
     */
    public static function problem(): ?array
    {
        if (! SiteAddress::isSecure()) {
            return WalletSettings::problem('no_https', (string) config('app.url'));
        }

        if ((curl_version()['features'] & CURL_VERSION_HTTP2) === 0) {
            return WalletSettings::problem('no_http2', 'cURL '.curl_version()['version']);
        }

        try {
            $response = Http::withHeaders(['apns-topic' => config('mobile-pass.apple.type_identifier')])
                ->withOptions(['version' => 2.0, 'cert' => [ApplePassBuilder::getCertificatePath(), ApplePassBuilder::getCertificatePassword()]])
                ->post(config('mobile-pass.apple.apple_push_base_url').'/'.str_repeat('0', 64), json_decode('{}'));
        } catch (Throwable $exception) {
            return WalletSettings::problem('no_connection', $exception->getMessage(), ['service' => 'Apple', 'host' => 'api.push.apple.com']);
        }

        $answer = $response->status().' '.$response->json('reason');

        return match (true) {
            $response->json('reason') === 'BadDeviceToken' => null,
            $response->serverError() || $response->tooManyRequests() => WalletSettings::problem('busy', $answer, ['service' => 'Apple']),
            default => WalletSettings::problem('apple_refuses', $answer),
        };
    }
}
