<?php

namespace App\Support;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Checks that the server is set up for everything the platform promises. Each result says
 * what is wrong and what stops working because of it, in words an owner can pass on.
 */
final class SystemHealth
{
    public const HEARTBEAT = 'scheduler-heartbeat';

    /** The scheduler runs every minute. A gap longer than this means it has stopped. */
    private const HEARTBEAT_LIMIT_MINUTES = 10;

    /**
     * Called every minute by the scheduler, so the page can tell that it is alive.
     */
    public static function beat(): void
    {
        Cache::put(self::HEARTBEAT, now()->getTimestamp(), now()->addWeek());
    }

    /**
     * @return array<int, array{key: string, state: string, detail: ?string}>
     */
    public static function checks(): array
    {
        return [
            self::scheduler(),
            self::result('plans', Plan::query()->where('is_active', true)->exists() ? 'good' : 'bad'),
            self::result('mail', MailSettings::isConfigured() ? 'good' : 'bad'),
            self::result('support', filled(SupportContact::details()['whatsapp']) ? 'good' : 'warn'),
            self::result('bank', SupportContact::hasBankDetails() ? 'good' : 'warn'),
            self::result('debug', config('app.debug') || ! app()->isProduction() ? 'bad' : 'good'),
            self::address(),
            self::result('https', request()->isSecure() ? 'good' : 'bad'),
            self::result('admin_password', self::adminsUseDefaultPassword() ? 'bad' : 'good'),
            self::result('storage', self::storageIsWritable() ? 'good' : 'bad'),
            self::result('migrations', self::hasPendingMigrations() ? 'bad' : 'good'),
            self::result('push', WebPush::publicKey() !== null && request()->isSecure() ? 'good' : 'warn'),
            self::appleWallet(),
            self::result('google_wallet', GoogleWallet::isConfigured() ? 'good' : 'off'),
        ];
    }

    /**
     * @return array{key: string, state: string, detail: ?string}
     */
    private static function address(): array
    {
        return SiteAddress::isCurrent()
            ? self::result('address', 'good')
            : self::result('address', 'bad', __('app.health_saved_address', ['address' => config('app.url')]));
    }

    /**
     * @return array{key: string, state: string, detail: ?string}
     */
    private static function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT);

        if ($last === null) {
            return self::result('scheduler', 'bad');
        }

        $at = Carbon::createFromTimestamp($last);

        return self::result(
            'scheduler',
            $at->lt(now()->subMinutes(self::HEARTBEAT_LIMIT_MINUTES)) ? 'bad' : 'good',
            __('app.health_last_run', ['time' => TimeAgo::label($at)]),
        );
    }

    /**
     * Apple's certificate ends after a year, and then no card can be added or updated.
     *
     * @return array{key: string, state: string, detail: ?string}
     */
    private static function appleWallet(): array
    {
        $date = ['date' => AppleWallet::expiresOn()];

        return match (true) {
            AppleWallet::hasExpired() => self::result('apple_certificate', 'bad', __('app.health_certificate_ended', $date)),
            AppleWallet::needsRenewal() => self::result('apple_certificate', 'warn', __('app.health_certificate_ends', $date)),
            default => self::result('apple_wallet', AppleWallet::isConfigured() ? 'good' : 'off'),
        };
    }

    /**
     * The demo data gives every account the password "password". An administrator who still
     * has it leaves the whole platform open.
     */
    private static function adminsUseDefaultPassword(): bool
    {
        return User::query()->where('is_admin', true)->get()->contains(
            fn (User $admin): bool => Hash::check('password', $admin->password),
        );
    }

    private static function storageIsWritable(): bool
    {
        return is_writable(storage_path('app/private')) && is_writable(storage_path('logs')) && is_writable(storage_path('framework/views'));
    }

    private static function hasPendingMigrations(): bool
    {
        try {
            $ran = app('migrator')->getRepository()->getRan();
            $files = app('migrator')->getMigrationFiles([database_path('migrations'), ...app('migrator')->paths()]);

            return array_diff(array_keys($files), $ran) !== [];
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * @return array{key: string, state: string, detail: ?string}
     */
    private static function result(string $key, string $state, ?string $detail = null): array
    {
        return ['key' => $key, 'state' => $state, 'detail' => $detail];
    }
}
