<?php

namespace App\Filament\Pages;

use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Support\ShopDashboard;
use BackedEnum;
use Filament\Pages\Dashboard as FilamentDashboard;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * The shop's home page. The owner sees today's figures, the week and what needs a look.
 * A cashier sees their tools and their own work, without the shop's totals.
 */
class Dashboard extends FilamentDashboard
{
    use InteractsWithShop;

    protected string $view = 'filament.pages.dashboard';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Today;

    protected static ?int $navigationSort = 0;

    public static function getNavigationLabel(): string
    {
        return __('app.nav_home');
    }

    public function getTitle(): string
    {
        return __('app.nav_home');
    }

    /** The page draws its own greeting. */
    public function getHeading(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $shop = static::shop();
        $isOwner = static::isOwner();
        $dashboard = new ShopDashboard($shop, static::staff());
        $steps = $isOwner ? $dashboard->firstSteps() : [];
        $isNew = $steps !== [] && $shop->isOperational() && $dashboard->isNew();
        $hasCards = $shop->hasFeature('loyalty_cards');
        $firstName = str(static::staff()->name)->before(' ')->toString();

        return [
            'shop' => $shop,
            'isOwner' => $isOwner,
            'isNew' => $isNew,
            'greeting' => __(now($shop->timezone)->hour < 12 ? 'app.good_morning' : 'app.good_evening', ['name' => $firstName]),
            'today' => now($shop->timezone)->locale(app()->getLocale())->isoFormat('dddd D MMMM'),
            'steps' => $steps,
            'program' => $isNew && $hasCards ? $shop->activeProgram() : null,
            'figures' => match (true) {
                $isNew => [],
                $isOwner => $dashboard->figures(),
                default => $dashboard->staffFigures(),
            },
            'attention' => $isOwner && ! $isNew ? $dashboard->attention() : [],
            'week' => $isOwner && ! $isNew ? $dashboard->week() : null,
            'recent' => $hasCards && ! $isNew ? $dashboard->recent(ownOnly: ! $isOwner) : null,
        ];
    }

    /**
     * Some shops never need every step, for example when the owner works alone.
     */
    public function hideFirstSteps(): void
    {
        abort_unless(static::isOwner(), 403);

        static::shop()->update(['first_steps_hidden_at' => now()]);
    }
}
