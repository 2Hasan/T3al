<?php

namespace App\Filament\Pages;

use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Support\ShopAnalytics;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Shop analytics for the owner: stamps, visits, new and returning customers, and the
 * busiest days and hours. Available on plans that include the analytics feature.
 */
class Analytics extends Page
{
    use InteractsWithShop;

    protected string $view = 'filament.pages.analytics';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Shop;

    protected static ?int $navigationSort = 1;

    #[Url(as: 'days')]
    public int $period = ShopAnalytics::DEFAULT_PERIOD;

    public static function canAccess(): bool
    {
        return static::shopHas('analytics') && static::isOwner();
    }

    public static function getNavigationLabel(): string
    {
        return __('app.analytics');
    }

    public function getTitle(): string
    {
        return __('app.analytics');
    }

    public function getSubheading(): string
    {
        return __('app.analytics_subtitle');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        // The period also comes from the address bar, so only the offered ones are used.
        if (! in_array($this->period, ShopAnalytics::PERIODS, true)) {
            $this->period = ShopAnalytics::DEFAULT_PERIOD;
        }

        return ['figures' => ShopAnalytics::for(static::shop(), $this->period)];
    }
}
