<?php

namespace App\Filament\Resources\LoyaltyPrograms\Pages;

use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use App\Models\LoyaltyProgram;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * The shop's cards: the one new customers get, drawn in full, and the earlier ones below it.
 */
class ManageLoyaltyPrograms extends Page
{
    use InteractsWithShop;

    protected static string $resource = LoyaltyProgramResource::class;

    protected string $view = 'filament.resources.loyalty-programs.index';

    public function getTitle(): string
    {
        return __('app.loyalty_cards');
    }

    public function getSubheading(): string
    {
        return __('app.loyalty_cards_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newCard')
                ->label(__('app.new_card'))
                ->icon(Heroicon::OutlinedPlus)
                ->url(fn (): string => LoyaltyProgramResource::getUrl('create')),
        ];
    }

    /**
     * @return Collection<int, LoyaltyProgram>
     */
    #[Computed]
    public function programs(): Collection
    {
        return static::shop()->loyaltyPrograms()
            ->withCount('loyaltyCards')
            ->withSum('loyaltyCards', 'lifetime_stamps')
            ->withSum('loyaltyCards', 'rewards_redeemed')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get();
    }

    public function makeCurrentAction(): Action
    {
        return Action::make('makeCurrent')
            ->label(__('app.make_current_card'))
            ->requiresConfirmation()
            ->modalDescription(__('app.make_current_card_help'))
            ->modalSubmitActionLabel(__('app.make_current_card'))
            ->action(function (array $arguments): void {
                abort_unless(LoyaltyProgramResource::canAccess(), 403);

                static::shop()->loyaltyPrograms()->findOrFail($arguments['program'])->makeCurrent();
                unset($this->programs);

                Notification::make()->title(__('app.current_card_changed'))->success()->send();
            });
    }
}
