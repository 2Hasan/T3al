<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\LoyaltyCard;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassDevice;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * Removes a customer for good, when they ask for their data to be deleted: the name, phone,
 * birthday, cards, stamps and wallet passes. Their orders stay without a name.
 */
class DeleteCustomer
{
    public function __construct(private SyncGoogleWalletPass $syncGoogleWalletPass) {}

    public function handle(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer->loyaltyCards()->get()->each(
                fn (LoyaltyCard $card) => $card->mobilePasses()->get()->each($this->deletePass(...)),
            );

            // The database removes the cards, their history and phone subscriptions with it.
            $customer->delete();
        });
    }

    private function deletePass(MobilePass $pass): void
    {
        $phones = $pass->registrations()->pluck('device_id');
        $pass->registrations()->delete();
        AppleMobilePassDevice::query()->whereKey($phones)->whereDoesntHave('registrations')->delete();

        if ($pass->platform === Platform::Google) {
            $this->syncGoogleWalletPass->forget($pass);
        }

        $pass->delete();
    }
}
