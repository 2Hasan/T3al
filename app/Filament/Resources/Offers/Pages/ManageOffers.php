<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Filament\Resources\Offers\OfferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageOffers extends ManageRecords
{
    protected static string $resource = OfferResource::class;

    public function getSubheading(): string
    {
        return __('app.offers_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('app.new_offer'))
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading(__('app.new_offer'))
                ->modalSubmitActionLabel(__('app.start_offer'))
                ->modalWidth('xl')
                ->createAnother(false),
        ];
    }
}
