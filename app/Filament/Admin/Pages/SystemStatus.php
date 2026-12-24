<?php

namespace App\Filament\Admin\Pages;

use App\Enums\PanelSection;
use App\Support\SystemHealth;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Whether the server is ready for real shops: what works, what does not, and what that
 * means for them.
 */
class SystemStatus extends Page
{
    protected string $view = 'filament.admin.pages.system-status';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Settings;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('app.system_status');
    }

    public function getTitle(): string
    {
        return __('app.system_status');
    }

    public function getSubheading(): string
    {
        return __('app.system_status_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recheck')
                ->label(__('app.check_again'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(fn () => null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $checks = collect(SystemHealth::checks());

        return [
            'problems' => $checks->where('state', 'bad')->values(),
            'suggestions' => $checks->where('state', 'warn')->values(),
            'optional' => $checks->where('state', 'off')->values(),
            'working' => $checks->where('state', 'good')->values(),
        ];
    }
}
