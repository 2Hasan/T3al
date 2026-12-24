<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use App\Support\StampCardPassBuilder;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * Keeps the Apple Wallet copy of a loyalty card in step with the card itself.
 */
class SyncAppleWalletPass
{
    /**
     * The pass for a customer who adds the card to their phone. It is made the first time.
     */
    public function create(LoyaltyCard $card): MobilePass
    {
        return DB::transaction(function () use ($card): MobilePass {
            // A second tap waits here until the first one has made the pass.
            LoyaltyCard::query()->lockForUpdate()->findOrFail($card->id);

            $pass = $this->refresh($card);

            if ($pass === null) {
                $pass = StampCardPassBuilder::forCard($card)->save();
                $card->attachMobilePass($pass);
            }

            return $pass;
        });
    }

    /**
     * Brings the pass up to date, if the customer has one. Phones that hold it are told when
     * something on it changed.
     */
    public function refresh(LoyaltyCard $card): ?MobilePass
    {
        $pass = $card->walletPass(Platform::Apple);

        if ($pass === null) {
            return null;
        }

        $pass->builder_name = StampCardPassBuilder::name();

        return StampCardPassBuilder::forCard($card, $pass)->save();
    }
}
