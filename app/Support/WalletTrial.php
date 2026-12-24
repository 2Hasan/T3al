<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A sample card that the administrator adds to a phone, to see that an account works before
 * customers are offered the button.
 */
final class WalletTrial
{
    public const MINUTES = 30;

    public static function url(string $platform): string
    {
        return URL::temporarySignedRoute('wallet.trial', now()->addMinutes(self::MINUTES), ['platform' => $platform]);
    }

    /**
     * The card from the marketing page. It is not in the database, so no phone can ask for it later.
     */
    public static function card(): LoyaltyCard
    {
        $program = new LoyaltyProgram([
            'name' => __('app.demo_program', locale: 'ar'),
            'reward_label' => __('app.demo_reward', locale: 'ar'),
            'stamps_required' => 10,
            'stamp_icon' => 'coffee',
        ]);
        $program->setRelation('merchant', new Merchant(['name' => __('app.demo_shop', locale: 'ar')]));

        $card = new LoyaltyCard(['code' => 'TRIAL'.Str::upper(Str::random(7)), 'stamps' => 3, 'rewards_available' => 0]);
        $card->setRelation('loyaltyProgram', $program);
        $card->setRelation('customer', new Customer(['name' => __('app.demo_customer', locale: 'ar')]));

        return $card;
    }
}
