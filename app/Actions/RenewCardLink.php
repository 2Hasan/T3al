<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Throwable;

/**
 * Gives a card a new code, for a customer whose link reached somebody else. The old link, QR
 * code and wallet copies stop working, and phones that followed the old link stop getting
 * order notifications. The balance stays as it is.
 */
class RenewCardLink
{
    public function __construct(private SyncWalletPasses $syncWalletPasses) {}

    public function handle(LoyaltyCard $card): void
    {
        DB::transaction(function () use ($card): void {
            $card->update(['code' => LoyaltyCard::generateCode()]);
            $card->pushSubscriptions()->delete();
        });

        $card->mobilePasses()->whereNull('expired_at')->get()->each($this->expire(...));

        $this->syncWalletPasses->handle($card);
    }

    /**
     * The pass is already marked as expired here when the wallet provider is told about it, so
     * a provider that is down only delays the change on the customer's phone.
     */
    private function expire(MobilePass $pass): void
    {
        try {
            $pass->expire();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
