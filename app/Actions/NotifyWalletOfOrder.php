<?php

namespace App\Actions;

use App\Enums\OrderNotice;
use App\Models\LoyaltyCard;
use App\Models\Order;
use App\Support\AppleWallet;
use App\Support\GoogleWallet;
use App\Support\PromptGoogleWalletClient;
use Spatie\LaravelMobilePass\Enums\Platform;

/**
 * Tells a customer about a ready order through the card in the phone's wallet. The customer has
 * nothing to turn on: having the card is enough.
 */
class NotifyWalletOfOrder
{
    public function __construct(
        private PromptGoogleWalletClient $google,
        private SyncGoogleWalletPass $syncGoogleWalletPass,
        private SyncAppleWalletPass $syncAppleWalletPass,
    ) {}

    /**
     * Google answers at once whether it took the notice, but not when the phone will show it.
     */
    public function handle(Order $order): OrderNotice
    {
        $card = $order->loyaltyCard;

        if ($card === null) {
            return OrderNotice::None;
        }

        $isOnIphone = rescue(fn (): bool => $this->refreshApple($card), false);
        $isOnAndroid = rescue(fn (): bool => $this->notifyGoogle($order, $card), false);

        return match (true) {
            $isOnIphone => OrderNotice::Phone,
            $isOnAndroid => OrderNotice::Wallet,
            default => OrderNotice::None,
        };
    }

    /**
     * Takes the order off the card when it is not waiting any more. The phone stays silent.
     */
    public function withdraw(Order $order): void
    {
        $card = $order->loyaltyCard;

        if ($card === null) {
            return;
        }

        rescue(fn () => $this->refreshApple($card));
        rescue(function () use ($card): void {
            $pass = $card->walletPass(Platform::Google);

            if ($pass !== null && GoogleWallet::isConfigured() && $card->readyOrder() === null) {
                $this->google->patchObject('loyaltyObject', $pass->content['googleObjectId'], ['messages' => []]);
            }
        });
    }

    private function refreshApple(LoyaltyCard $card): bool
    {
        $pass = $this->syncAppleWalletPass->refresh($card);

        return $pass !== null && AppleWallet::isConfigured() && $pass->registrations()->exists();
    }

    private function notifyGoogle(Order $order, LoyaltyCard $card): bool
    {
        $pass = $card->walletPass(Platform::Google);

        return $pass !== null
            && GoogleWallet::isConfigured()
            && $this->google->notify($pass->content['googleObjectId'], $this->syncGoogleWalletPass->orderNotice($order));
    }
}
