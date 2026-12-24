<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use Illuminate\Support\Facades\DB;

/**
 * Gives a card a new code, for a customer whose link reached somebody else. The old link, QR
 * code and wallet copies stop working, and phones that followed the old link stop getting
 * order notifications. The balance stays as it is.
 */
class RenewCardLink
{
    public function handle(LoyaltyCard $card): void
    {
        DB::transaction(function () use ($card): void {
            $card->update(['code' => LoyaltyCard::generateCode()]);
            $card->pushSubscriptions()->delete();
            $card->mobilePasses()->whereNull('expired_at')->get()->each->expire();
        });
    }
}
