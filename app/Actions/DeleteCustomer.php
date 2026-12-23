<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\LoyaltyCard;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * Removes a customer for good, when they ask for their data to be deleted: the name, phone,
 * birthday, cards, stamps and wallet passes. Their orders stay without a name.
 */
class DeleteCustomer
{
    public function handle(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer->loyaltyCards()->get()->each(function (LoyaltyCard $card): void {
                $card->mobilePasses()->get()->each(function (MobilePass $pass): void {
                    $pass->registrations()->delete();
                    $pass->delete();
                });
            });

            // The database removes the cards, their history and phone subscriptions with it.
            $customer->delete();
        });
    }
}
