<?php

namespace App\Filament\Resources\LoyaltyPrograms\Pages;

use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use Filament\Resources\Pages\EditRecord;

class EditLoyaltyProgram extends EditRecord
{
    protected static string $resource = LoyaltyProgramResource::class;

    public function getTitle(): string
    {
        return __('app.edit_design');
    }

    public function getSubheading(): string
    {
        return __('app.card_design_subtitle');
    }

    /**
     * Saving counts as choosing the design, also for an owner who keeps the first one.
     */
    protected function afterSave(): void
    {
        $this->getRecord()->touch();
    }

    protected function getRedirectUrl(): string
    {
        return LoyaltyProgramResource::getUrl();
    }
}
