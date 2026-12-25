<?php

namespace App\Enums;

/**
 * How a customer hears about a ready order.
 */
enum OrderNotice
{
    /** It rings right away. */
    case Phone;

    /** Google Wallet has it, and decides when to show it. */
    case Wallet;

    case None;

    /**
     * What the cashier is told about it.
     */
    public function label(): string
    {
        return match ($this) {
            self::Phone => __('app.order_phone_notified'),
            self::Wallet => __('app.order_wallet_notified'),
            self::None => __('app.order_phone_not_following'),
        };
    }
}
