<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use App\Support\GoogleWallet;
use App\Support\PromptGoogleWalletClient;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\LaravelMobilePass\Actions\Google\NotifyGoogleOfPassUpdateAction;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * Sends a changed card to Google, which updates it on the customer's phone, and then a notice when
 * there is good news. Google shows three notices a day for each card and refuses the rest, so the
 * card itself never waits for one.
 */
class NotifyGoogleWallet extends NotifyGoogleOfPassUpdateAction
{
    private const STAMP_NOTICES_A_DAY = 2;

    private const DAY_IN_SECONDS = 86400;

    public function __construct(private PromptGoogleWalletClient $google, private SyncGoogleWalletPass $syncGoogleWalletPass)
    {
        parent::__construct($google);
    }

    public function execute(MobilePass $mobilePass): void
    {
        if (! GoogleWallet::isConfigured()) {
            return;
        }

        rescue(function () use ($mobilePass): void {
            /** @var LoyaltyCard $card */
            $card = $mobilePass->model;

            // An earlier design that did not reach Google goes first.
            if ($card->loyaltyProgram->google_class_synced_at === null) {
                $this->syncGoogleWalletPass->syncClass($card->loyaltyProgram);
            }

            $this->google->patchObject('loyaltyObject', $mobilePass->content['googleObjectId'], $mobilePass->content['googleObjectPayload']);

            if ($mobilePass->expired_at === null && isset($mobilePass->content['googleNotice'])) {
                $this->notify($mobilePass, $card);
            }
        });
    }

    /**
     * Where the shop also announces orders, stamps leave one notice of the day for them.
     */
    private function notify(MobilePass $mobilePass, LoyaltyCard $card): void
    {
        $send = fn (): bool => $this->google->notify($mobilePass->content['googleObjectId'], $mobilePass->content['googleNotice']);

        $card->merchant->hasFeature('order_queue')
            ? RateLimiter::attempt("google-stamp-notice:{$card->id}", self::STAMP_NOTICES_A_DAY, $send, self::DAY_IN_SECONDS)
            : $send();
    }
}
