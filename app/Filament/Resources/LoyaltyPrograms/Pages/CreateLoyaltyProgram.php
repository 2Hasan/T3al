<?php

namespace App\Filament\Resources\LoyaltyPrograms\Pages;

use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLoyaltyProgram extends CreateRecord
{
    protected static string $resource = LoyaltyProgramResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('app.new_card');
    }

    public function getSubheading(): string
    {
        return __('app.new_card_subtitle');
    }

    /** A shop hands out one card at a time, so the new one replaces the previous one. */
    protected function afterCreate(): void
    {
        if ($this->getRecord()->is_active) {
            $this->getRecord()->makeCurrent();
        }
    }

    protected function getRedirectUrl(): string
    {
        return LoyaltyProgramResource::getUrl();
    }
}
