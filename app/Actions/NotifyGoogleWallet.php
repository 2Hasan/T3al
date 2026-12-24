<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use App\Support\GoogleWallet;
use Spatie\LaravelMobilePass\Actions\Google\NotifyGoogleOfPassUpdateAction;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Spatie\LaravelMobilePass\Support\Google\GoogleWalletClient;

/**
 * Sends a changed card to Google, which updates it on the customer's phone and shows a notice.
 */
class NotifyGoogleWallet extends NotifyGoogleOfPassUpdateAction
{
    public function __construct(GoogleWalletClient $client, private SyncGoogleWalletPass $syncGoogleWalletPass)
    {
        parent::__construct($client);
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

            $this->client->patchObject('loyaltyObject', $mobilePass->content['googleObjectId'], [
                ...$mobilePass->content['googleObjectPayload'],
                'notifyPreference' => 'NOTIFY_ON_UPDATE',
            ]);
        });
    }
}
