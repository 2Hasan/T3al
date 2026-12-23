<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Resources\Merchants\MerchantResource;
use App\Filament\Admin\Resources\Merchants\Pages\ViewMerchant;
use App\Filament\Pages\Auth\Login;
use Filament\Panel;
use Illuminate\Contracts\View\View;

/**
 * Internal panel for T3al staff. Only users flagged is_admin can enter it.
 */
class AdminPanelProvider extends BrandedPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $this->branded($panel)
            ->id('admin')
            ->path('admin')
            ->domain(config('t3al.domains.admin') ?: null)
            ->brandName('T3al Admin')
            ->brandLogo(fn (): View => view('filament.brand', ['label' => __('app.admin_panel')]))
            ->login(Login::class)
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages');

        return $this->withBackLinks($panel, [
            ViewMerchant::class => MerchantResource::class,
        ]);
    }
}
