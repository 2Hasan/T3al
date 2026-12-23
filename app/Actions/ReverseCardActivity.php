<?php

namespace App\Actions;

use App\Exceptions\ActivityCannotBeReversed;
use App\Models\CardActivity;
use App\Models\LoyaltyCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Undoes the latest operation on a card and restores the balance from before it. The
 * operation stays in the log, marked as undone, with the name of the person who did it.
 */
class ReverseCardActivity
{
    /** Cashiers can fix their own mistake for this long. After that, only the owner can. */
    public const STAFF_WINDOW_MINUTES = 15;

    public function __construct(private SyncWalletPasses $syncWalletPasses) {}

    /**
     * @throws ActivityCannotBeReversed
     */
    public function handle(CardActivity $activity, User $by): LoyaltyCard
    {
        $card = DB::transaction(function () use ($activity, $by): LoyaltyCard {
            /** @var LoyaltyCard $card */
            $card = LoyaltyCard::query()->with(['merchant', 'loyaltyProgram'])->lockForUpdate()->findOrFail($activity->loyalty_card_id);
            $latest = $card->activities()->counted()->latest('id')->first();

            if ($latest === null || ! $latest->is($activity) || ! self::allowed($latest, $card, $by)) {
                throw new ActivityCannotBeReversed;
            }

            $card->update($latest->card_before);
            $latest->update(['reversed_at' => now(), 'reversed_by' => $by->id]);

            return $card;
        });

        $this->syncWalletPasses->handle($card);

        return $card;
    }

    /**
     * Whether this person may undo this operation, given that it is the card's latest one.
     */
    public static function allowed(CardActivity $activity, LoyaltyCard $card, User $by): bool
    {
        if ($activity->isReversed() || $activity->card_before === null) {
            return false;
        }

        if ($by->isOwnerOf($card->merchant)) {
            return true;
        }

        return $activity->user_id === $by->id
            && $activity->created_at->gte(now()->subMinutes(self::STAFF_WINDOW_MINUTES));
    }
}
