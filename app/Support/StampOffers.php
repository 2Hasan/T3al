<?php

namespace App\Support;

use App\Enums\OfferType;
use App\Models\LoyaltyCard;
use App\Models\Merchant;
use App\Models\Offer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Works out which offers apply to a card and how many bonus stamps they add. The till
 * calls it inside the stamp transaction, before the card's last visit is updated, and
 * the customer's page uses the same rules, so both always agree.
 */
class StampOffers
{
    /** A single scan never gets more bonus than this, whatever the offers say. */
    public const MAX_BONUS_PER_SCAN = 10;

    /**
     * The offers this card gets on a visit right now: the best multiplier of the day,
     * every win-back offer it qualifies for, and the best birthday offer.
     *
     * @return Collection<int, Offer>
     */
    public static function applying(LoyaltyCard $card, Merchant $shop, CarbonInterface $now): Collection
    {
        if (! $shop->hasFeature('smart_offers')) {
            return collect();
        }

        $offers = Offer::query()->where('merchant_id', $shop->id)->where('is_active', true)->get();
        $localNow = $now->copy()->setTimezone($shop->timezone);

        $multiplier = $offers
            ->where('type', OfferType::Multiplier)
            ->filter(fn (Offer $offer): bool => $offer->multiplier > 1 && $offer->runsOn($localNow->dayOfWeek))
            ->sortByDesc('multiplier')
            ->first();

        $winBack = $offers
            ->where('type', OfferType::WinBack)
            ->filter(fn (Offer $offer): bool => $card->last_visit_at !== null
                && $offer->inactive_days !== null
                && $card->last_visit_at->lte($now->copy()->subDays($offer->inactive_days)));

        $birthday = self::hasUnusedBirthday($card, $shop, $localNow)
            ? $offers->where('type', OfferType::Birthday)->sortByDesc('bonus_stamps')->first()
            : null;

        return collect([$multiplier, ...$winBack, $birthday])->filter()->values();
    }

    /**
     * @return array{bonus: int, birthday: bool}
     */
    public static function bonusFor(LoyaltyCard $card, Merchant $shop, int $quantity, CarbonInterface $now): array
    {
        $offers = self::applying($card, $shop, $now);

        $bonus = $offers->sum(fn (Offer $offer): int => $offer->type === OfferType::Multiplier
            ? $quantity * ($offer->multiplier - 1)
            : $offer->bonus_stamps);

        return [
            'bonus' => min($bonus, self::MAX_BONUS_PER_SCAN),
            'birthday' => $offers->contains('type', OfferType::Birthday),
        ];
    }

    /**
     * The birthday offer works once a year, on the customer's birthday in the shop's time.
     */
    private static function hasUnusedBirthday(LoyaltyCard $card, Merchant $shop, CarbonInterface $localNow): bool
    {
        $birthday = $card->customer?->birthday;
        $usedThisYear = $card->birthday_bonus_at?->copy()->setTimezone($shop->timezone)->year === $localNow->year;

        return $birthday !== null && ! $usedThisYear && Birthday::isOn($birthday, $localNow);
    }
}
