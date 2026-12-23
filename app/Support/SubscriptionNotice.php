<?php

namespace App\Support;

use App\Enums\MerchantStatus;
use App\Filament\Pages\Subscription;
use App\Models\Merchant;
use App\Models\User;

/**
 * The line at the top of the shop panel about the shop's period: a quiet reminder in the
 * last days, and a clear explanation once the shop has stopped. Cashiers only see the
 * second one, because they cannot renew.
 */
final class SubscriptionNotice
{
    /** Reminders start this many days before the period ends. */
    public const REMIND_FROM_DAYS = 5;

    /**
     * @return array{tone: string, title: string, text: string, url: ?string}|null
     */
    public static function for(Merchant $shop, User $user): ?array
    {
        $isOwner = $user->isOwnerOf($shop);

        if (! $shop->isOperational()) {
            return [
                'tone' => 'bad',
                'title' => __('app.notice_stopped_title'),
                'text' => $isOwner ? __('app.notice_stopped_owner') : __('app.notice_stopped_staff'),
                'url' => $isOwner ? Subscription::getUrl() : null,
            ];
        }

        $days = $shop->daysLeft();

        if (! $isOwner || $days === null || $days > self::REMIND_FROM_DAYS) {
            return null;
        }

        return [
            'tone' => 'warn',
            'title' => trans_choice($shop->status === MerchantStatus::Trial ? 'app.notice_trial_ends' : 'app.notice_period_ends', $days, ['count' => $days]),
            'text' => __('app.notice_renew_text'),
            'url' => Subscription::getUrl(),
        ];
    }
}
