<?php

namespace App\Support;

use App\Filament\Admin\Pages\Dashboard as AdminDashboard;
use App\Filament\Admin\Resources\Merchants\MerchantResource;
use App\Filament\Admin\Resources\Payments\PaymentResource;
use App\Filament\Admin\Resources\Plans\PlanResource;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanCard;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Facades\Filament;

/**
 * The bar at the bottom of the screen on phones. It only offers pages the person can
 * open, and keeps the scan button in the middle. The fifth place opens the full menu.
 */
final class BottomNavigation
{
    /**
     * @return array{items: array<int, array{label: string, url: string, icon: string, active: bool}>, scan: ?array{label: string, url: string, active: bool}}
     */
    public static function build(): array
    {
        if (Filament::getCurrentPanel()?->getId() === 'admin') {
            return ['items' => self::adminItems(), 'scan' => null];
        }

        $items = [self::item(__('app.nav_home'), Dashboard::getUrl(), 'heroicon-o-home', Dashboard::getRouteName())];

        if (OrderResource::canAccess()) {
            $items[] = self::item(__('app.orders'), OrderResource::getUrl(), 'heroicon-o-clipboard-document-list', OrderResource::getRouteBaseName());
        }

        if (LoyaltyCardResource::canAccess()) {
            $items[] = self::item(__('app.customers'), LoyaltyCardResource::getUrl(), 'heroicon-o-users', LoyaltyCardResource::getRouteBaseName());
        } elseif (ScanCard::canAccess()) {
            $items[] = self::item(__('app.nav_new_customer'), ScanCard::getUrl(['action' => 'registerCustomer']), 'heroicon-o-user-plus');
        }

        if (! ScanCard::canAccess()) {
            return ['items' => $items, 'scan' => null];
        }

        // Three pages and the menu button leave two places on each side of the scan button.
        if (count($items) < 3) {
            $items[] = self::item(__('app.nav_profile'), Filament::getProfileUrl(), 'heroicon-o-user-circle');
        }

        return [
            'items' => $items,
            'scan' => ['label' => __('app.action_scan'), 'url' => ScanCard::getUrl(), 'active' => request()->routeIs(ScanCard::getRouteName())],
        ];
    }

    /**
     * @return array<int, array{label: string, url: string, icon: string, active: bool}>
     */
    private static function adminItems(): array
    {
        return [
            self::item(__('app.nav_home'), AdminDashboard::getUrl(), 'heroicon-o-home', AdminDashboard::getRouteName()),
            self::item(__('app.admin_shops'), MerchantResource::getUrl(), 'heroicon-o-building-storefront', MerchantResource::getRouteBaseName()),
            self::item(__('app.admin_payments'), PaymentResource::getUrl(), 'heroicon-o-banknotes', PaymentResource::getRouteBaseName()),
            self::item(__('app.admin_plans'), PlanResource::getUrl(), 'heroicon-o-rectangle-stack', PlanResource::getRouteBaseName()),
        ];
    }

    /**
     * @return array{label: string, url: string, icon: string, active: bool}
     */
    private static function item(string $label, string $url, string $icon, ?string $route = null): array
    {
        return [
            'label' => $label,
            'url' => $url,
            'icon' => $icon,
            'active' => $route !== null && request()->routeIs($route, $route.'.*'),
        ];
    }
}
