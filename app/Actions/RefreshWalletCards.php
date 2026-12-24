<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use Illuminate\Database\Eloquent\Builder;

/**
 * Brings the wallet cards of a program up to date after the shop changes its design, name or
 * logo. A busy shop has thousands of them, so the queue does what is left after the first ones.
 */
class RefreshWalletCards
{
    private const AT_ONCE = 25;

    public function __construct(
        private SyncWalletPasses $syncWalletPasses,
        private SyncGoogleWalletPass $syncGoogleWalletPass,
    ) {}

    public function handle(LoyaltyProgram $program, int $after = 0): void
    {
        if ($after === 0 && $program->google_class_synced_at !== null) {
            rescue(fn () => $this->syncGoogleWalletPass->syncClass($program));
        }

        $cards = $program->loyaltyCards()
            ->whereHas('mobilePasses', fn (Builder $passes) => $passes->whereNull('expired_at'))
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(self::AT_ONCE)
            ->get();

        $cards->each(fn (LoyaltyCard $card) => $this->syncWalletPasses->handle($card));

        if ($cards->count() === self::AT_ONCE) {
            $last = $cards->last()->id;

            dispatch(static fn () => app(self::class)->handle($program, $last));
        }
    }
}
