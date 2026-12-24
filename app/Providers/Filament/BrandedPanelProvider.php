<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Http\Middleware\SetLocale;
use App\Support\Brand;
use App\Support\InitialsAvatarProvider;
use Filament\Actions\Action;
use Filament\Enums\UserMenuPosition;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * What the shop panel and the admin panel share: the look, the layout, the language
 * switch and the middleware.
 */
abstract class BrandedPanelProvider extends PanelProvider
{
    protected function branded(Panel $panel): Panel
    {
        return $panel
            ->brandLogoHeight('2.75rem')
            ->favicon(Brand::picture('favicon.svg'))
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->font(Brand::FONT, provider: LocalFontProvider::class)
            ->colors(Brand::panelColors())
            ->viteTheme('resources/css/filament/theme.css')
            ->profile(EditProfile::class)
            ->topbar(false)
            ->collapsibleNavigationGroups(false)
            ->breadcrumbs(false)
            ->globalSearch(false)
            ->sidebarWidth('17.5rem')
            ->maxContentWidth(Width::SevenExtraLarge)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->userMenuItems([
                Action::make('language')
                    ->label(fn (): string => __('app.switch_language'))
                    ->icon(Heroicon::OutlinedLanguage)
                    ->url(fn (): string => route('locale.switch', app()->getLocale() === 'ar' ? 'en' : 'ar')),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('components.head-icons'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.form-messages'))
            ->renderHook(PanelsRenderHook::CONTENT_BEFORE, fn (): View => view('filament.top-bar'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): View => view('filament.period-notice'))
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn (): View => view('filament.bottom-nav'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.auth-bar'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.connection-notice'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.late-answers'))
            ->registerErrorNotification(
                title: fn (): string => __('app.request_failed'),
                body: fn (): string => __('app.request_failed_help'),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }

    /**
     * A link above the heading of an inner page, back to the list it was opened from.
     *
     * @param  array<class-string, class-string>  $lists  The page's class and the resource it belongs to.
     */
    protected function withBackLinks(Panel $panel, array $lists): Panel
    {
        foreach ($lists as $page => $resource) {
            $panel->renderHook(
                PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE,
                fn (): View => view('filament.back-link', ['url' => $resource::getUrl(), 'label' => $resource::getNavigationLabel()]),
                scopes: $page,
            );
        }

        return $panel;
    }
}
