<?php

namespace App\Actions;

use App\Enums\MerchantStatus;
use App\Models\Merchant;

/**
 * Suspends shops whose trial or paid period has ended. Run daily, after midnight in
 * Bahrain, so a shop can work until the end of its last day.
 */
class SuspendExpiredMerchants
{
    /**
     * @return int number of shops suspended
     */
    public function handle(): int
    {
        $startOfToday = now(config('t3al.timezone'))->startOfDay()->utc();

        $expired = Merchant::query()
            ->where('status', '!=', MerchantStatus::Suspended->value)
            ->where(function ($query) use ($startOfToday) {
                $query->where(function ($trial) use ($startOfToday) {
                    $trial->where('status', MerchantStatus::Trial->value)
                        ->where('trial_ends_at', '<', $startOfToday);
                })->orWhere(function ($paid) use ($startOfToday) {
                    $paid->where('status', MerchantStatus::Active->value)
                        ->where('paid_until', '<', $startOfToday);
                });
            });

        return $expired->update(['status' => MerchantStatus::Suspended->value]);
    }
}
