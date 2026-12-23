<?php

namespace App\Actions;

use App\Filament\Pages\Subscription;
use App\Mail\SubscriptionEnding;
use App\Models\Merchant;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the owners of shops whose period ends soon, so nobody is stopped without
 * warning. Run once a day.
 */
class RemindEndingShops
{
    /** An owner hears about it a week before, and again on the day before the end. */
    public const DAYS = [7, 1];

    /**
     * @return int number of emails sent
     */
    public function handle(): int
    {
        if (! MailSettings::isConfigured()) {
            return 0;
        }

        $sent = 0;

        Merchant::query()
            ->endingWithin(max(self::DAYS))
            ->with('owners')
            ->get()
            ->filter(fn (Merchant $shop): bool => in_array($shop->daysLeft(), self::DAYS, true))
            ->each(function (Merchant $shop) use (&$sent): void {
                foreach ($shop->owners as $owner) {
                    $sent += $this->send($shop, $owner->email);
                }
            });

        return $sent;
    }

    /**
     * One address that refuses the email must not keep the other owners from theirs.
     */
    private function send(Merchant $shop, string $email): int
    {
        try {
            Mail::to($email)->send(new SubscriptionEnding(
                $shop,
                $shop->daysLeft(),
                Subscription::getUrl(panel: 'merchant', tenant: $shop),
            ));

            return 1;
        } catch (Throwable $exception) {
            report($exception);

            return 0;
        }
    }
}
