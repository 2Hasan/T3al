<?php

namespace App\Filament\Resources\Branches;

use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\Branches\Pages\ManageBranches;
use App\Models\Branch;
use App\Models\Merchant;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Branches are what the subscription is billed on: each branch costs the plan's price.
 */
class BranchResource extends Resource
{
    use InteractsWithShop;

    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Shop;

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        $shop = Filament::getTenant();

        return $shop instanceof Merchant && $shop->isOperational() && static::isOwner();
    }

    public static function getNavigationLabel(): string
    {
        return __('app.branches');
    }

    public static function getModelLabel(): string
    {
        return __('app.branch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.branches');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBranches::route('/'),
        ];
    }
}
