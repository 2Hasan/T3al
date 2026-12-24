<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\PushSubscription;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sends notifications to phones through the browser's own push service. The message is
 * encrypted for the phone (RFC 8291) and signed with this site's key (RFC 8292), so no
 * outside company account is needed. The key pair is created on first use.
 */
final class WebPush
{
    /**
     * The push services that browsers use. The address comes from the visitor's browser,
     * so anything else is refused: the server must never call an address a visitor chose.
     */
    private const HOSTS = [
        'fcm.googleapis.com',
        'push.services.mozilla.com',
        'push.apple.com',
        'notify.windows.com',
    ];

    /** The fixed bytes in front of a raw P-256 point that turn it into a public key file. */
    private const P256_PUBLIC_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private const RECORD_SIZE = 4096;

    /** A "ready" notice is useless after an hour, so the service may drop it then. */
    private const TIME_TO_LIVE = 3600;

    /**
     * The public key the browser needs to subscribe, or null when keys cannot be read.
     */
    public static function publicKey(): ?string
    {
        try {
            return self::keys()['public'];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public static function isAllowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        $host = strtolower($parts['host'] ?? '');

        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user'])) {
            return false;
        }

        // Programs disagree about where a name with other characters ends.
        if (preg_match('/\A[a-z0-9.-]+\z/', $host) !== 1) {
            return false;
        }

        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sends one message to one phone. A phone that no longer accepts messages is removed.
     *
     * @param  array<string, mixed>  $message
     */
    public static function send(PushSubscription $subscription, array $message): bool
    {
        if (! self::isAllowedEndpoint($subscription->endpoint)) {
            $subscription->delete();

            return false;
        }

        try {
            $response = self::post($subscription, json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        // The phone is gone, so every card it followed stops trying it.
        if (in_array($response->status(), [403, 404, 410], true)) {
            PushSubscription::query()->where('endpoint_hash', $subscription->endpoint_hash)->delete();
        }

        return $response->successful();
    }

    private static function post(PushSubscription $subscription, string $payload): Response
    {
        $body = self::encrypt(
            $payload,
            self::decode($subscription->public_key),
            self::decode($subscription->auth_token),
        );

        return Http::withHeaders([
            'Authorization' => self::authorization($subscription->endpoint),
            'Content-Encoding' => 'aes128gcm',
            'TTL' => (string) self::TIME_TO_LIVE,
            'Urgency' => 'high',
        ])
            ->withOptions(['allow_redirects' => false])
            ->connectTimeout(3)
            ->timeout(8)
            ->withBody($body, 'application/octet-stream')
            ->post($subscription->endpoint);
    }

    /**
     * Encrypts a message for one browser (RFC 8291, aes128gcm). The last two arguments
     * exist so a test can check the result against the example in the standard.
     */
    public static function encrypt(string $payload, string $phoneKey, string $authSecret, ?string $senderPrivateKey = null, ?string $salt = null): string
    {
        $salt ??= random_bytes(16);
        $sender = $senderPrivateKey === null ? self::newPrivateKey() : openssl_pkey_get_private($senderPrivateKey);
        $senderPublic = self::publicPoint($sender);
        $shared = openssl_pkey_derive(self::publicKeyFile($phoneKey), $sender, 32);

        if ($shared === false) {
            throw new RuntimeException('The browser sent a key that cannot be used.');
        }

        $keyMaterial = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$phoneKey.$senderPublic, $authSecret);
        $contentKey = hash_hkdf('sha256', $keyMaterial, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $keyMaterial, 12, "Content-Encoding: nonce\0", $salt);

        // 0x02 marks the end of the last (and only) record.
        $encrypted = openssl_encrypt($payload."\x02", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', self::RECORD_SIZE).chr(strlen($senderPublic)).$senderPublic.$encrypted.$tag;
    }

    /**
     * The signed header that proves the message comes from this site.
     */
    private static function authorization(string $endpoint): string
    {
        $keys = self::keys();
        $claims = [
            'aud' => 'https://'.parse_url($endpoint, PHP_URL_HOST),
            'exp' => now()->addHours(12)->getTimestamp(),
            'sub' => config('app.url'),
        ];
        $unsigned = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::encode(json_encode($claims, JSON_UNESCAPED_SLASHES));

        openssl_sign($unsigned, $signature, $keys['private'], OPENSSL_ALGO_SHA256);

        return 'vapid t='.$unsigned.'.'.self::encode(self::rawSignature($signature)).', k='.$keys['public'];
    }

    /**
     * OpenSSL returns a signature as two numbers of varying length. The standard wants
     * both numbers side by side, 32 bytes each.
     */
    private static function rawSignature(string $signature): string
    {
        $firstLength = ord($signature[3]);
        $first = substr($signature, 4, $firstLength);
        $second = substr($signature, 6 + $firstLength, ord($signature[5 + $firstLength]));

        return str_pad(ltrim($first, "\0"), 32, "\0", STR_PAD_LEFT)
            .str_pad(ltrim($second, "\0"), 32, "\0", STR_PAD_LEFT);
    }

    /**
     * @return array{public: string, private: string}
     */
    private static function keys(): array
    {
        $keys = AppSetting::read(AppSetting::PUSH);

        if (isset($keys['public'], $keys['private'])) {
            return $keys;
        }

        $private = self::newPrivateKey();
        openssl_pkey_export($private, $privateFile);
        $new = ['public' => self::encode(self::publicPoint($private)), 'private' => $privateFile];

        // Two first requests at the same moment must end up with the same key pair.
        $saved = AppSetting::query()->createOrFirst(['key' => AppSetting::PUSH], ['value' => $new]);

        if ($saved->wasRecentlyCreated || AppSetting::read(AppSetting::PUSH) !== []) {
            return $saved->value;
        }

        // The saved pair was locked with an older APP_KEY. Phones sign up again by themselves.
        AppSetting::store(AppSetting::PUSH, $new);

        return $new;
    }

    private static function newPrivateKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);

        if ($key === false) {
            throw new RuntimeException('OpenSSL could not create a key on this server.');
        }

        return $key;
    }

    private static function publicPoint(\OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);

        return "\x04"
            .str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
            .str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function publicKeyFile(string $point): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode(hex2bin(self::P256_PUBLIC_PREFIX).$point), 64, "\n")
            .'-----END PUBLIC KEY-----';
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }

    /**
     * Whether the browser's keys have the right shape: a P-256 point and 16 secret bytes.
     */
    public static function areValidKeys(string $publicKey, string $authToken): bool
    {
        $point = self::decode($publicKey);

        return strlen($point) === 65
            && $point[0] === "\x04"
            && strlen(self::decode($authToken)) === 16
            && openssl_pkey_get_public(self::publicKeyFile($point)) !== false;
    }

    public static function endpointHash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /**
     * Groups notices about the same order, so a phone never shows two for one order.
     */
    public static function tag(string $kind, int|string $id): string
    {
        return Str::slug($kind.'-'.$id);
    }
}
