<?php

namespace App\Providers\Filament;

use App\Enums\PanelSection;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Auth\ResetPassword;
use App\Filament\Pages\Tenancy\EditShop;
use App\Filament\Pages\Tenancy\RegisterMerchant;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Filament\Resources\LoyaltyCards\Pages\ViewLoyaltyCard;
use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use App\Filament\Resources\LoyaltyPrograms\Pages\CreateLoyaltyProgram;
use App\Filament\Resources\LoyaltyPrograms\Pages\EditLoyaltyProgram;
use App\Models\Merchant;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

/**
 * The shop panel: owners and cashiers. Served at /app, or on its own subdomain when one
 * is configured.
 */
class MerchantPanelProvider extends BrandedPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $this->branded($panel)
            ->default()
            ->id('merchant')
            ->path('app')
            ->domain(config('t3al.domains.panel') ?: null)
            ->brandName('T3al')
            ->brandLogo(fn (): View => view('filament.brand'))
            ->login(Login::class)
            ->registration(Register::class)
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            ->tenant(Merchant::class, slugAttribute: 'slug')
            ->tenantRegistration(RegisterMerchant::class)
            ->tenantProfile(EditShop::class)
            ->navigationItems([
                NavigationItem::make('shop-settings')
                    ->label(fn (): string => __('app.shop_settings'))
                    ->group(PanelSection::Shop)
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->sort(5)
                    ->url(fn (): string => EditShop::getUrl())
                    ->isActiveWhen(fn (): bool => request()->routeIs(EditShop::getRouteName()))
                    ->visible(fn (): bool => EditShop::canView(Filament::getTenant())),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn (): View => view('filament.auth-aside'),
                scopes: [Login::class, Register::class, RequestPasswordReset::class, ResetPassword::class, RegisterMerchant::class],
            );

        return $this->withBackLinks($panel, [
            ViewLoyaltyCard::class => LoyaltyCardResource::class,
            CreateLoyaltyProgram::class => LoyaltyProgramResource::class,
            EditLoyaltyProgram::class => LoyaltyProgramResource::class,
        ]);
    }
}
