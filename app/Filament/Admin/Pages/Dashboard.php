<?php

namespace App\Filament\Admin\Pages;

use App\Enums\PanelSection;
use App\Models\Merchant;
use App\Models\Payment;
use App\Support\PlatformOverview;
use BackedEnum;
use Filament\Pages\Dashboard as FilamentDashboard;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * The platform owner's home page: income first, then the shops that need a call.
 */
class Dashboard extends FilamentDashboard
{
    protected string $view = 'filament.admin.pages.dashboard';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Platform;

    protected static ?int $navigationSort = 0;

    public static function getNavigationLabel(): string
    {
        return __('app.nav_home');
    }

    public function getTitle(): string
    {
        return __('app.nav_home');
    }

    /** The page starts with the income figure, which says more than a title. */
    public function getHeading(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'collected' => PlatformOverview::collected(),
            'collectedLastMonth' => PlatformOverview::collected(1),
            'monthlyIncome' => PlatformOverview::monthlyIncome(),
            'months' => PlatformOverview::collectedByMonth(),
            'shops' => PlatformOverview::shops(),
            'endingSoon' => PlatformOverview::endingSoon(),
            'newShops' => Merchant::query()->latest()->latest('id')->limit(5)->get(),
            'payments' => Payment::query()->with('merchant')->latest('paid_on')->latest('id')->limit(5)->get(),
        ];
    }
}
