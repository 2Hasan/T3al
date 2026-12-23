<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Models\LoyaltyCard;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\User;

/**
 * Records an order at the counter. The number is the one on the shop's own receipt, so the
 * same number may come back another day. A customer without a card has no phone to notify,
 * but the order still shows on the counter screen.
 */
class PlaceOrder
{
    public const MAX_NUMBER = 9999;

    public const MAX_NOTE_LENGTH = 200;

    public function handle(Merchant $shop, ?LoyaltyCard $card, int $number, ?string $note, User $by): Order
    {
        return Order::query()->create([
            'merchant_id' => $shop->id,
            'loyalty_card_id' => $card?->id,
            'created_by' => $by->id,
            'number' => $number,
            'note' => filled($note) ? trim($note) : null,
            'status' => OrderStatus::Preparing,
        ]);
    }

    /**
     * @return array<int, string>
     */
    public static function numberRules(): array
    {
        return ['required', 'integer', 'min:1', 'max:'.self::MAX_NUMBER];
    }

    /**
     * @return array<int, string>
     */
    public static function noteRules(): array
    {
        return ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH];
    }
}
