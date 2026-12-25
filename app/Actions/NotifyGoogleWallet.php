<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use App\Support\GoogleWallet;
use App\Support\PromptGoogleWalletClient;
use Spatie\LaravelMobilePass\Actions\Google\NotifyGoogleOfPassUpdateAction;
use Spatie\LaravelMobilePass\Exceptions\GoogleWalletRequestFailed;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * Sends a changed card to Google, which updates it on the customer's phone, and then a notice when
 * there is good news. Google shows three notices a day for each card and refuses the rest, so the
 * card itself never waits for one.
 */
class NotifyGoogleWallet extends NotifyGoogleOfPassUpdateAction
{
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
                $this->notify($mobilePass);
            }
        });
    }

    private function notify(MobilePass $mobilePass): void
    {
        try {
            $this->google->addMessage('loyaltyObject', $mobilePass->content['googleObjectId'], $mobilePass->content['googleNotice']);
        } catch (GoogleWalletRequestFailed $exception) {
            // The customer has had today's notices, and the card is already up to date.
            if (! str_contains($exception->body, 'QuotaExceeded')) {
                throw $exception;
            }
        }
    }
}
