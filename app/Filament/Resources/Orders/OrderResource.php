<?php

namespace App\Filament\Resources\Orders;

use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Order;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Orders at the counter: staff record an order, mark it ready when it is prepared, and mark
 * it collected when the customer picks it up. Available on plans that include the
 * order_queue feature.
 */
class OrderResource extends Resource
{
    use InteractsWithShop;

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Today;

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return static::shopHas('order_queue');
    }

    public static function getNavigationLabel(): string
    {
        return __('app.orders');
    }

    /** How many orders are waiting, so the menu shows it from any page. */
    public static function getNavigationBadge(): ?string
    {
        $open = static::shop()->orders()->current()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getModelLabel(): string
    {
        return __('app.order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.orders');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOrders::route('/'),
        ];
    }
}
