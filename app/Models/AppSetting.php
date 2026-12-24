<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Platform-wide settings edited from the admin panel. Secrets such as the SMTP
 * password are stored encrypted by the 'encrypted:array' cast.
 */
#[Fillable(['key', 'value'])]
class AppSetting extends Model
{
    public const MAIL = 'mail';

    /** Bank details and contact number that shops see on their subscription page. */
    public const BILLING = 'billing';

    /** The key pair that identifies this site to browser push services. */
    public const PUSH = 'push';

    /** The certificate that signs cards for Apple Wallet. */
    public const APPLE_WALLET = 'apple_wallet';

    /** The account that gives out cards in Google Wallet. */
    public const GOOGLE_WALLET = 'google_wallet';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'encrypted:array',
        ];
    }

    /**
     * What was saved, or nothing at all when it cannot be read any more. That happens after
     * the server's APP_KEY has changed: the page then asks for the settings again instead
     * of failing.
     *
     * @return array<string, mixed>
     */
    public static function read(string $key): array
    {
        try {
            return static::query()->where('key', $key)->value('value') ?? [];
        } catch (DecryptException) {
            return [];
        }
    }

    /**
     * Replaces the saved row. An update would first compare it with the old value, which
     * may no longer be readable.
     *
     * @param  array<string, mixed>  $values
     */
    public static function store(string $key, array $values): void
    {
        DB::transaction(function () use ($key, $values): void {
            static::query()->where('key', $key)->delete();
            static::query()->create(['key' => $key, 'value' => $values]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public static function mail(): array
    {
        return static::read(self::MAIL);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeMail(array $values): void
    {
        static::store(self::MAIL, $values);
    }
}
