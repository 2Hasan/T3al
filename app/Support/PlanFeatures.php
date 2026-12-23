<?php

namespace App\Support;

/**
 * Features the owner can switch on per plan. Add a key here when a new feature
 * ships, then add its label in lang/ar and lang/en, and it can be sold immediately.
 */
class PlanFeatures
{
    /**
     * Apple and Google Wallet are part of loyalty cards, so they are not listed here.
     *
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return [
            'loyalty_cards',
            'order_queue',
            'smart_offers',
            'analytics',
        ];
    }

    /**
     * Offers and analytics work with stamps, so a plan that sells them without loyalty
     * cards would give the shop empty pages.
     *
     * @param  array<int, string>  $features
     */
    public static function lackLoyaltyCards(array $features): bool
    {
        return array_intersect(['smart_offers', 'analytics'], $features) !== [] && ! in_array('loyalty_cards', $features, true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::keys() as $key) {
            $options[$key] = __('app.feature_'.$key);
        }

        return $options;
    }

    /**
     * One line on what each feature gives the shop.
     *
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        $descriptions = [];

        foreach (self::keys() as $key) {
            $descriptions[$key] = __('app.feature_'.$key.'_help');
        }

        return $descriptions;
    }
}
