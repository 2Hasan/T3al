<?php

namespace App\Support;

use App\Exceptions\WalletFileRefused;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassRegistration;

/**
 * The certificate that signs cards for Apple Wallet. Its key is made here and never leaves the
 * server: the admin takes a request file to Apple and brings back a certificate, so no Mac and no
 * password are needed.
 */
final class AppleCertificate
{
    public const REQUEST_NAME = 'T3al.certSigningRequest';

    /**
     * A name for the cards that nobody else uses, made from this site's address: "pass.com.example.t3al".
     */
    public static function suggestedIdentifier(): string
    {
        $host = Str::chopStart((string) parse_url((string) config('app.url'), PHP_URL_HOST), 'www.');
        $isPublicName = str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === false;

        return $isPublicName ? 'pass.'.implode('.', array_reverse(explode('.', $host))).'.t3al' : 'pass.t3al.cards';
    }

    /**
     * The file Apple asks for before it makes a certificate. It stays the same until its certificate
     * arrives, so a second download never spoils the first.
     */
    public static function request(): string
    {
        $key = WalletSettings::apple()['pending_key'] ?? null;

        if (blank($key)) {
            $key = self::newKey();
            WalletSettings::saveApple(['pending_key' => $key]);
        }

        $privateKey = openssl_pkey_get_private($key);
        $request = openssl_csr_new(['commonName' => 'T3al'], $privateKey, self::options());

        if ($request === false || ! openssl_csr_export($request, $file)) {
            throw new RuntimeException('OpenSSL could not make a certificate request on this server.');
        }

        return $file;
    }

    /**
     * Checks the file that Apple gave and starts signing with it.
     *
     * @throws WalletFileRefused
     */
    public static function install(string $file): void
    {
        $certificate = self::read($file);
        $details = openssl_x509_parse($certificate);
        $type = $details['subject']['UID'] ?? null;
        $team = $details['subject']['OU'] ?? null;

        if (! is_string($type) || ! is_string($team) || ! str_starts_with($type, 'pass.')) {
            throw new WalletFileRefused('other_kind');
        }

        if ($details['validTo_time_t'] <= now()->getTimestamp()) {
            throw new WalletFileRefused('expired');
        }

        $authority = (string) file_get_contents(config('services.apple_wallet.authority_path'));

        if (openssl_x509_verify($certificate, $authority) !== 1) {
            throw new WalletFileRefused('not_from_apple');
        }

        $saved = WalletSettings::apple();
        $key = self::keyOf($certificate, $saved) ?? throw new WalletFileRefused('other_request');
        $password = Str::random(40);

        if (! openssl_pkcs12_export($certificate, $package, $key, $password, ['extracerts' => [$authority]])) {
            throw new RuntimeException('OpenSSL could not pack the certificate with its key.');
        }

        WalletSettings::saveApple([
            'type_identifier' => $type,
            'team_identifier' => $team,
            'certificate' => base64_encode($package),
            'certificate_password' => $password,
            'expires_at' => $details['validTo_time_t'],
            // Cards on phones carry this secret, so it stays the same when the certificate is renewed.
            'webservice_secret' => $saved['webservice_secret'] ?? Str::random(40),
            'offered' => $saved['offered'] ?? true,
            'pending_key' => null,
        ]);

        // Apple refuses messages about cards of another identifier.
        AppleMobilePassRegistration::query()->where('pass_type_id', '!=', $type)->delete();
    }

    /**
     * Apple gives the certificate as bare bytes. Some programs save it as text.
     */
    private static function read(string $file): OpenSSLCertificate
    {
        $text = str_contains($file, '-----BEGIN CERTIFICATE-----')
            ? $file
            : "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($file), 64, "\n").'-----END CERTIFICATE-----';

        $certificate = @openssl_x509_read($text);

        return $certificate === false ? throw new WalletFileRefused('not_certificate') : $certificate;
    }

    /**
     * The key this certificate was made for: the one waiting for it, or the one in use when the same
     * file is uploaded again.
     *
     * @param  array<string, mixed>  $saved
     */
    private static function keyOf(OpenSSLCertificate $certificate, array $saved): ?string
    {
        $inUse = [];

        if (filled($saved['certificate'] ?? null)) {
            openssl_pkcs12_read(base64_decode($saved['certificate']), $inUse, $saved['certificate_password']);
        }

        foreach ([$saved['pending_key'] ?? null, $inUse['pkey'] ?? null] as $key) {
            if (filled($key) && openssl_x509_check_private_key($certificate, $key)) {
                return $key;
            }
        }

        return null;
    }

    private static function newKey(): string
    {
        $key = openssl_pkey_new(self::options());

        if (! $key instanceof OpenSSLAsymmetricKey || ! openssl_pkey_export($key, $file, options: self::options())) {
            throw new RuntimeException('OpenSSL could not create a key on this server.');
        }

        return $file;
    }

    /**
     * @return array<string, mixed>
     */
    private static function options(): array
    {
        return [
            'config' => resource_path('wallet/openssl.cnf'),
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
            'digest_alg' => 'sha256',
        ];
    }
}
