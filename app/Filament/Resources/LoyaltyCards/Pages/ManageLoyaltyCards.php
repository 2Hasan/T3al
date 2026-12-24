<?php

namespace App\Filament\Resources\LoyaltyCards\Pages;

use App\Filament\Pages\ScanCard;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Support\CustomerExport;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageLoyaltyCards extends ManageRecords
{
    protected static string $resource = LoyaltyCardResource::class;

    public function getSubheading(): string
    {
        return __('app.customers_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newCustomer')
                ->label(__('app.new_customer'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->url(fn (): string => ScanCard::getUrl(['action' => 'registerCustomer'])),
            Action::make('export')
                ->label(__('app.export_customers'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): StreamedResponse {
                    abort_unless(LoyaltyCardResource::canAccess(), 403);

                    return CustomerExport::download(Filament::getTenant());
                }),
        ];
    }
}
