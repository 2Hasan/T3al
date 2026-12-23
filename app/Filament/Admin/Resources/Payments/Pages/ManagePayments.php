<?php

namespace App\Filament\Admin\Resources\Payments\Pages;

use App\Filament\Admin\Resources\Merchants\MerchantResource;
use App\Filament\Admin\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePayments extends ManageRecords
{
    protected static string $resource = PaymentResource::class;

    public function getSubheading(): string
    {
        return __('app.payments_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [MerchantResource::recordPaymentAction()];
    }
}
