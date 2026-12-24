<?php

namespace App\Actions;

use App\Support\AppleWallet;
use Illuminate\Http\Client\Response;
use Spatie\LaravelMobilePass\Actions\Apple\NotifyAppleOfPassUpdateAction;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassRegistration;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * Tells the phones that hold a card that it changed, and Wallet then fetches it again. A phone
 * that cannot be reached is reported and does not keep the news from the others.
 */
class NotifyApplePhones extends NotifyAppleOfPassUpdateAction
{
    public function execute(MobilePass $mobilePass): void
    {
        if (! AppleWallet::isConfigured()) {
            return;
        }

        $mobilePass->registrations->each(
            fn (AppleMobilePassRegistration $phone) => rescue(fn () => $this->notifyUpdate($phone)),
        );
    }

    protected function handleResponse(AppleMobilePassRegistration $registration, Response $response): void
    {
        // The address of the phone is not valid, so it will never get an update.
        if ($response->json('reason') === 'BadDeviceToken') {
            $registration->delete();

            return;
        }

        parent::handleResponse($registration, $response);
    }
}
