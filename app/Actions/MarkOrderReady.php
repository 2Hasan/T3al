<?php

namespace App\Actions;

use App\Enums\OrderNotice;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Support\Brand;
use App\Support\SiteAddress;
use App\Support\WebPush;

use function Illuminate\Support\defer;

/**
 * Marks an order as ready and tells the customer. Browsers show a notice at once, so phones that
 * allowed it are told that way, after the page has answered: a slow push service never keeps the
 * cashier waiting. The card in the phone's wallet is for everybody else.
 */
class MarkOrderReady
{
    public function __construct(private NotifyWalletOfOrder $notifyWalletOfOrder) {}

    public function handle(Order $order): OrderNotice
    {
        $order->markReady();

        $phones = $order->loyaltyCard?->pushSubscriptions()->get() ?? collect();

        if ($phones->isEmpty()) {
            return $this->notifyWalletOfOrder->handle($order);
        }

        defer(function () use ($order, $phones): void {
            $told = $phones->filter(fn (PushSubscription $phone): bool => WebPush::send($phone, self::message($order, $phone->locale)));

            if ($told->isEmpty()) {
                $this->notifyWalletOfOrder->handle($order);
            }
        });

        return OrderNotice::Phone;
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
