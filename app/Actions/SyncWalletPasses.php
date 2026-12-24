<?php

namespace App\Actions;

use App\Models\LoyaltyCard;

/**
 * Brings every wallet copy of a card up to date after its balance changes.
 * A problem with a wallet must never undo a stamp the cashier just gave,
 * so failures are reported rather than thrown.
 */
class SyncWalletPasses
{
    public function __construct(
        private SyncAppleWalletPass $syncAppleWalletPass,
        private SyncGoogleWalletPass $syncGoogleWalletPass,
    ) {}

    public function handle(LoyaltyCard $card): void
    {
        rescue(fn () => $this->syncAppleWalletPass->refresh($card));
        rescue(fn () => $this->syncGoogleWalletPass->refresh($card));
    }
}
