<?php

namespace App\Actions;

use App\Models\Order;
use App\Models\PushSubscription;
use App\Support\Brand;
use App\Support\SiteAddress;
use App\Support\WebPush;

use function Illuminate\Support\defer;

/**
 * Marks an order as ready and tells the customer: through the card in the phone's wallet, and
 * through the browser of every phone that asked for it. Browser notices go out after the page has
 * answered, so a slow push service never keeps the cashier waiting.
 */
class MarkOrderReady
{
    public function __construct(private NotifyWalletOfOrder $notifyWalletOfOrder) {}

    /**
     * @return bool whether a phone is being told
     */
    public function handle(Order $order): bool
    {
        $order->markReady();
        $isToldByWallet = $this->notifyWalletOfOrder->handle($order);

        $phones = $order->loyaltyCard?->pushSubscriptions()->get() ?? collect();

        if ($phones->isNotEmpty()) {
            defer(fn () => $phones->each(
                fn (PushSubscription $phone): bool => WebPush::send($phone, self::message($order, $phone->locale)),
            ));
        }

        return $isToldByWallet || $phones->isNotEmpty();
    }

    /**
     * @return array<string, string>
     */
    public static function message(Order $order, string $locale): array
    {
        $shop = $order->merchant;

        return SiteAddress::inMessages(fn (): array => [
            'title' => __('app.push_ready_title', ['number' => $order->number], $locale),
            'body' => __('app.push_ready_body', ['shop' => $shop->name], $locale),
            'icon' => $shop->logoUrl() ?? Brand::picture('icons/icon-192.png'),
            'badge' => Brand::picture('icons/badge-96.png'),
            'tag' => WebPush::tag('order', $order->id),
            'url' => route('cards.show', $order->loyaltyCard),
            'lang' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
        ]);
    }
}
