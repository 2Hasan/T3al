<?php

namespace App\Filament\Concerns;

use App\Models\Merchant;
use App\Models\User;
use Filament\Facades\Filament;

/**
 * Shared by the shop panel's pages: the open shop, the signed-in person, and the two
 * questions every screen asks: is this the owner, and does the plan include this tool?
 */
trait InteractsWithShop
{
    protected static function shop(): Merchant
    {
        /** @var Merchant */
        return Filament::getTenant();
    }

    protected static function staff(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }

    protected static function isOwner(): bool
    {
        return static::staff()->isOwnerOf(static::shop());
    }

    /**
     * Whether the shop is running and its plan includes the feature.
     */
    protected static function shopHas(string $feature): bool
    {
        $shop = Filament::getTenant();

        return $shop instanceof Merchant && $shop->isOperational() && $shop->hasFeature($feature);
    }
}
