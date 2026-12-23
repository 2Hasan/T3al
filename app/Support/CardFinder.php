<?php

namespace App\Support;

use App\Models\LoyaltyCard;
use App\Models\Merchant;

/**
 * Finds a customer's card from whatever the cashier has: the scanned QR, the card link,
 * the card number or the customer's phone number. Only this shop's cards are searched.
 */
final class CardFinder
{
    public static function find(Merchant $shop, string $term): ?LoyaltyCard
    {
        $term = Digits::latin(trim($term));

        if ($term === '') {
            return null;
        }

        $card = $shop->loyaltyCards()->where('code', self::codeFrom($term))->first();

        if ($card === null && BahrainPhone::isValid($term)) {
            $card = $shop->loyaltyCards()
                ->whereRelation('customer', 'phone', BahrainPhone::normalize($term))
                ->latest('id')
                ->first();
        }

        return $card;
    }

    /**
     * The card code inside a scanned text. The QR holds the code itself, and the link
     * the customer received ends with it.
     */
    private static function codeFrom(string $term): string
    {
        $code = preg_match('~/c/([A-Za-z0-9]+)~', $term, $match) ? $match[1] : $term;

        return strtoupper($code);
    }
}
