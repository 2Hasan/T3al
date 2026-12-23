<?php

namespace App\Filament\Resources\LoyaltyCards\Pages;

use App\Actions\DeleteCustomer;
use App\Actions\RenewCardLink;
use App\Actions\ReverseCardActivity;
use App\Exceptions\ActivityCannotBeReversed;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Models\CardActivity;
use App\Models\LoyaltyCard;
use App\Support\BahrainPhone;
use App\Support\Birthday;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * One customer: the card as they see it, their figures, their history, and the owner's
 * tools to correct details, replace the card link or delete the customer.
 */
class ViewLoyaltyCard extends Page
{
    use InteractsWithRecord;
    use InteractsWithShop;

    private const HISTORY_STEP = 10;

    protected static string $resource = LoyaltyCardResource::class;

    protected string $view = 'filament.resources.loyalty-cards.view';

    #[Locked]
    public int $historyLimit = self::HISTORY_STEP;

    public function mount(string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->card()->customer->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('whatsapp')
                ->label(__('app.whatsapp'))
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->url(fn (): string => LoyaltyCardResource::whatsappUrl($this->card()), shouldOpenInNewTab: true),
            Action::make('editCustomer')
                ->label(__('app.edit'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->modalHeading(__('app.edit_customer'))
                ->modalSubmitActionLabel(__('app.save'))
                ->modalWidth('md')
                ->fillForm(fn (): array => [
                    'name' => $this->card()->customer->name,
                    'phone' => substr($this->card()->customer->phone, 3),
                    'birth_day' => $this->card()->customer->birthday?->day,
                    'birth_month' => $this->card()->customer->birthday?->month,
                ])
                ->schema(fn (): array => LoyaltyCardResource::customerFields($this->card()->customer))
                ->action(function (array $data): void {
                    $this->card()->customer->update([
                        'name' => $data['name'],
                        'phone' => BahrainPhone::normalize($data['phone']),
                        ...(array_key_exists('birth_day', $data) ? ['birthday' => Birthday::date($data['birth_day'], $data['birth_month'])] : []),
                    ]);

                    Notification::make()->title(__('app.saved'))->success()->send();
                }),
            ActionGroup::make([
                Action::make('rotateLink')
                    ->label(__('app.card_rotate_link'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->modalDescription(__('app.card_rotate_link_help'))
                    ->modalSubmitActionLabel(__('app.card_rotate_link'))
                    ->action(function (RenewCardLink $renewCardLink): void {
                        $renewCardLink->handle($this->card());

                        Notification::make()->title(__('app.card_link_rotated'))->success()->send();

                        $this->redirect(LoyaltyCardResource::getUrl('view', ['record' => $this->card()]));
                    }),
                Action::make('deleteCustomer')
                    ->label(__('app.delete_customer'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (): string => __('app.delete_customer_heading', ['name' => $this->card()->customer->name]))
                    ->modalDescription(__('app.delete_customer_help'))
                    ->modalSubmitActionLabel(__('app.delete_forever'))
                    ->action(function (DeleteCustomer $deleteCustomer): void {
                        $deleteCustomer->handle($this->card()->customer);

                        Notification::make()->title(__('app.customer_deleted'))->success()->send();

                        $this->redirect(LoyaltyCardResource::getUrl());
                    }),
            ])
                ->label(__('app.more'))
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->color('gray')
                ->button(),
        ];
    }

    public function undo(int $activityId, ReverseCardActivity $reverseCardActivity): void
    {
        $activity = $this->card()->activities()->findOrFail($activityId);

        try {
            $reverseCardActivity->handle($activity, static::staff());
            Notification::make()->title(__('app.undone'))->body($activity->summary())->success()->send();
        } catch (ActivityCannotBeReversed $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }

        $this->card()->refresh();
        unset($this->history);
    }

    /**
     * @return Collection<int, CardActivity>
     */
    #[Computed]
    public function history(): Collection
    {
        return $this->card()->activities()->with(['user', 'reversedBy'])->latest('id')->limit($this->historyLimit)->get();
    }

    #[Computed]
    public function hasMoreHistory(): bool
    {
        return $this->card()->activities()->count() > $this->historyLimit;
    }

    public function showMoreHistory(): void
    {
        $this->historyLimit += self::HISTORY_STEP * 2;
        unset($this->history, $this->hasMoreHistory);
    }

    public function undoableId(): ?int
    {
        $latest = $this->history->first(fn (CardActivity $activity): bool => ! $activity->isReversed());

        return $latest !== null && ReverseCardActivity::allowed($latest, $this->card(), static::staff()) ? $latest->id : null;
    }

    public function card(): LoyaltyCard
    {
        /** @var LoyaltyCard */
        return $this->getRecord()->loadMissing(['customer', 'loyaltyProgram', 'merchant']);
    }
}
