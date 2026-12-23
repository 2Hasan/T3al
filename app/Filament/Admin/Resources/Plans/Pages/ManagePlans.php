<?php

namespace App\Filament\Admin\Resources\Plans\Pages;

use App\Filament\Admin\Resources\Plans\PlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManagePlans extends ManageRecords
{
    protected static string $resource = PlanResource::class;

    public function getSubheading(): string
    {
        return __('app.plans_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('app.new_plan'))
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading(__('app.new_plan'))
                ->modalWidth('2xl')
                ->createAnother(false),
        ];
    }
}
