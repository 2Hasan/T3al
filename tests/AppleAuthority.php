<?php

namespace Tests;

use App\Models\AppSetting;
use App\Support\AppleCertificate;
use App\Support\WalletSettings;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use OpenSSLCertificateSigningRequest;

/**
 * Plays Apple in the tests: an authority of its own, which signs the certificates that the real
 * one gives back for a request file.
 */
final class AppleAuthority
{
    public const TYPE = 'pass.app.t3al.test';

    public const TEAM = 'TEAMID1234';

    /** @var array<string, array{certificate: OpenSSLCertificate, key: OpenSSLAsymmetricKey, path: string}> */
    private static array $authorities = [];

    private static ?string $privateKey = null;

    /** @var array<string, mixed>|null */
    private static ?array $installed = null;

    /**
     * Makes the app trust this authority instead of the real one.
     */
    public static function trust(): void
    {
        config(['services.apple_wallet.authority_path' => self::authority('Apple')['path']]);
    }

    /**
     * Sets up Apple Wallet the way the admin page does, without going through its steps.
     */
    public static function install(): void
    {
        self::trust();

        if (self::$installed === null) {
            AppSetting::store(AppSetting::APPLE_WALLET, ['pending_key' => self::privateKey()]);
            AppleCertificate::install(self::certificateFor(self::privateKey()));
            self::$installed = WalletSettings::apple();
        }

        AppSetting::store(AppSetting::APPLE_WALLET, self::$installed);
        WalletSettings::apply();
    }

    /**
     * The file Apple lets people download: a certificate for this key, in DER form.
     */
    public static function certificateFor(string $privateKey, string $type = self::TYPE, string $team = self::TEAM, string $signedBy = 'Apple', int $days = 396): string
    {
        $authority = self::authority($signedBy);

        $certificate = openssl_csr_sign(self::request([
            'UID' => $type,
            'commonName' => 'Pass Type ID: '.$type,
            'organizationalUnitName' => $team,
            'organizationName' => 'T3al Test',
            'countryName' => 'BH',
        ], $privateKey), $authority['certificate'], $authority['key'], $days, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));

        openssl_x509_export($certificate, $pem);

        return self::der($pem);
    }

    public static function der(string $pem): string
    {
        return base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $pem));
    }

    /**
     * One key for every test that does not care which key it is, because making one is slow.
     */
    public static function privateKey(): string
    {
        return self::$privateKey ??= self::newKey();
    }

    public static function newKey(): string
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);

        return $pem;
    }

    /**
     * @return array{certificate: OpenSSLCertificate, key: OpenSSLAsymmetricKey, path: string}
     */
    private static function authority(string $name): array
    {
        if (! isset(self::$authorities[$name])) {
            $key = openssl_pkey_get_private(self::newKey());
            $certificate = openssl_csr_sign(self::request(['commonName' => $name.' Test Authority'], $key), null, $key, 3650, ['digest_alg' => 'sha256'], 1);
            openssl_x509_export($certificate, $pem);

            $path = tempnam(sys_get_temp_dir(), 'authority');
            file_put_contents($path, $pem);
            register_shutdown_function(fn () => @unlink($path));

            self::$authorities[$name] = ['certificate' => $certificate, 'key' => $key, 'path' => $path];
        }

        return self::$authorities[$name];
    }

    /**
     * @param  array<string, string>  $subject
     */
    private static function request(array $subject, OpenSSLAsymmetricKey|string $privateKey): OpenSSLCertificateSigningRequest
    {
        $key = is_string($privateKey) ? openssl_pkey_get_private($privateKey) : $privateKey;

        return openssl_csr_new($subject, $key, ['digest_alg' => 'sha256']);
    }
}
