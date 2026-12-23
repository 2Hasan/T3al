<?php

namespace App\Filament\Admin\Resources\Merchants\RelationManagers;

use App\Filament\Admin\Resources\Payments\PaymentResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('app.payment_history');
    }

    public function table(Table $table): Table
    {
        return PaymentResource::listing($table, withShop: false)
            ->heading(__('app.payment_history'))
            ->emptyStateDescription(__('app.no_payments_help'));
    }

    /**
     * Draws the list again after a payment was recorded with the button above it.
     */
    #[On('shop-changed')]
    public function showNewPayment(): void
    {
        $this->flushCachedTableRecords();
    }
}
