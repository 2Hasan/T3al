<?php

namespace App\Filament\Pages;

use App\Actions\AddStamp;
use App\Actions\IssueLoyaltyCard;
use App\Actions\PlaceOrder;
use App\Actions\RedeemReward;
use App\Actions\ReverseCardActivity;
use App\Enums\PanelSection;
use App\Exceptions\ActivityCannotBeReversed;
use App\Exceptions\NoRewardAvailable;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Models\CardActivity;
use App\Models\LoyaltyCard;
use App\Models\Offer;
use App\Support\BahrainPhone;
use App\Support\Birthday;
use App\Support\CardFinder;
use App\Support\Digits;
use App\Support\StampOffers;
use App\Support\SupportContact;
use BackedEnum;
use chillerlan\QRCode\QRCode;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * The till screen. Cashiers scan or type a card, stamp it, redeem a reward, start an order
 * for the customer, register new customers and hand them their card.
 */
class ScanCard extends Page
{
    use InteractsWithShop;

    private const LOOKUPS_PER_MINUTE = 30;

    protected string $view = 'filament.pages.scan-card';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Today;

    protected static ?int $navigationSort = 1;

    public string $search = '';

    #[Locked]
    public ?int $cardId = null;

    public bool $showCardLink = false;

    /** A phone number that was searched and has no card yet, offered for registration. */
    public ?string $unknownPhone = null;

    public int $quantity = 1;

    public string $orderNumber = '';

    public string $orderNote = '';

    public static function canAccess(): bool
    {
        return static::shopHas('loyalty_cards');
    }

    public function getTitle(): string
    {
        return __('app.scan_card');
    }

    public static function getNavigationLabel(): string
    {
        return __('app.scan_card');
    }

    public function getSubheading(): string
    {
        return __('app.scan_subtitle');
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [$this->registerCustomerAction()];
    }

    public function registerCustomerAction(): Action
    {
        return Action::make('registerCustomer')
            ->label(__('app.new_customer'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('gray')
            ->modalHeading(__('app.register_customer'))
            ->modalDescription(__('app.register_customer_help'))
            ->modalSubmitActionLabel(__('app.register_and_give_card'))
            ->modalWidth('md')
            ->fillForm(fn (array $arguments): array => ['phone' => $arguments['phone'] ?? null])
            ->schema([
                TextInput::make('phone')
                    ->label(__('app.phone_number'))
                    ->tel()
                    ->required()
                    ->maxLength(20)
                    ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'tel', 'autocomplete' => 'off'])
                    ->placeholder(__('app.phone_placeholder'))
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! BahrainPhone::isValid((string) $value)) {
                            $fail(__('app.invalid_phone'));
                        }
                    }),
                TextInput::make('name')
                    ->label(__('app.customer_name'))
                    ->required()
                    ->maxLength(60)
                    ->extraInputAttributes(['autocomplete' => 'off']),
                LoyaltyCardResource::birthdayField(static::shop()),
            ])
            ->action(function (array $data, IssueLoyaltyCard $issueLoyaltyCard): void {
                $this->registerCustomer($data['name'], $data['phone'], Birthday::date($data['birth_day'] ?? null, $data['birth_month'] ?? null), $issueLoyaltyCard);
            });
    }

    protected function registerCustomer(string $name, string $phone, ?string $birthday, IssueLoyaltyCard $issueLoyaltyCard): void
    {
        $program = static::shop()->activeProgram();

        if ($program === null) {
            Notification::make()
                ->title(__('app.no_active_program'))
                ->body(__('app.owner_must_activate'))
                ->danger()
                ->send();

            return;
        }

        $card = $issueLoyaltyCard->handle($program, $name, $phone, $birthday);

        $this->open($card);
        $this->showCardLink = true;

        Notification::make()
            ->title($card->wasRecentlyCreated ? __('app.customer_registered') : __('app.customer_already_registered'))
            ->body(__('app.ask_customer_scan'))
            ->success()
            ->send();
    }

    public function toggleCardLink(): void
    {
        $this->showCardLink = ! $this->showCardLink;
    }

    public function lookup(): void
    {
        $this->resetErrorBag();
        $this->unknownPhone = null;
        $term = trim($this->search);

        if ($term === '') {
            $this->addError('search', __('app.search_empty'));

            return;
        }

        if ($this->openCardFor($term)) {
            return;
        }

        $this->unknownPhone = BahrainPhone::isValid($term) ? $term : null;
        $this->addError('search', $this->unknownPhone === null ? __('app.card_not_found') : __('app.phone_not_registered'));
    }

    public function lookupScanned(string $code): void
    {
        $this->reset('search', 'unknownPhone');
        $this->resetErrorBag();

        if (! $this->openCardFor(mb_substr($code, 0, 300))) {
            $this->addError('search', __('app.scanned_not_a_card'));
        }
    }

    /**
     * Opens the card a cashier typed or scanned, and says whether there is one.
     */
    protected function openCardFor(string $term): bool
    {
        if (! $this->withinLookupLimit()) {
            throw ValidationException::withMessages(['search' => __('app.lookup_limit')]);
        }

        $card = CardFinder::find(static::shop(), $term);

        if ($card === null) {
            $this->cardId = null;
            unset($this->card);

            return false;
        }

        $this->open($card);

        return true;
    }

    public function addStamp(AddStamp $addStamp, ?int $quantity = null): void
    {
        $card = $this->card;

        if ($card === null) {
            return;
        }

        $quantity = max(1, min(AddStamp::MAX_STAMPS_PER_SCAN, $quantity ?? $this->quantity));
        $rewardsBefore = $card->rewards_available;
        $lifetimeBefore = $card->lifetime_stamps;

        $card = $addStamp->handle($card, static::staff(), $quantity);
        $this->refreshCard();

        // Stamps beyond the scanned quantity came from an active offer.
        $bonus = ($card->lifetime_stamps - $lifetimeBefore) - $quantity;
        $earnedReward = $card->rewards_available > $rewardsBefore;

        Notification::make()
            ->title($earnedReward
                ? __('app.reward_earned')
                : trans_choice('app.stamps_added', $quantity, ['count' => $quantity]))
            ->body($bonus > 0
                ? __('app.offer_bonus_applied', ['stamps' => trans_choice('app.stamps_count', $bonus, ['count' => $bonus])])
                : null)
            ->success()
            ->send();
    }

    public function redeem(RedeemReward $redeemReward): void
    {
        $card = $this->card;

        if ($card === null) {
            return;
        }

        try {
            $redeemReward->handle($card, static::staff());
        } catch (NoRewardAvailable $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->refreshCard();
        Notification::make()
            ->title(__('app.reward_given'))
            ->body($card->loyaltyProgram->reward_label)
            ->success()
            ->send();
    }

    /**
     * Takes back the last operation on the open card, for a stamp given by mistake.
     */
    public function undo(int $activityId, ReverseCardActivity $reverseCardActivity): void
    {
        $activity = $this->card?->activities()->find($activityId);

        if ($activity === null) {
            return;
        }

        try {
            $reverseCardActivity->handle($activity, static::staff());
        } catch (ActivityCannotBeReversed $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        } finally {
            $this->refreshCard();
        }

        Notification::make()->title(__('app.undone'))->body($activity->summary())->success()->send();
    }

    /**
     * Starts an order for the open card, so the cashier does not have to look it up again.
     */
    public function submitOrder(PlaceOrder $placeOrder): void
    {
        abort_unless($this->canTakeOrders(), 403);

        $card = $this->card;

        if ($card === null) {
            return;
        }

        $this->orderNumber = Digits::latin($this->orderNumber);

        $data = $this->validate(
            ['orderNumber' => PlaceOrder::numberRules(), 'orderNote' => PlaceOrder::noteRules()],
            attributes: ['orderNumber' => __('app.order_number'), 'orderNote' => __('app.order_note')],
        );

        $order = $placeOrder->handle(static::shop(), $card, (int) $data['orderNumber'], $data['orderNote'], static::staff());
        $this->reset('orderNumber', 'orderNote');
        $this->dispatch('refresh-sidebar');

        Notification::make()
            ->title(__('app.order_created_number', ['number' => $order->number]))
            ->body(__('app.order_created_help'))
            ->success()
            ->send();
    }

    public function clear(): void
    {
        $this->reset('search', 'cardId', 'showCardLink', 'unknownPhone', 'quantity', 'orderNumber', 'orderNote');
        $this->resetErrorBag();
        unset($this->card, $this->activities, $this->recentActivities);
        $this->dispatch('card-closed');
    }

    public function canTakeOrders(): bool
    {
        return static::shopHas('order_queue');
    }

    /**
     * @return array{url: string, qrCode: string, whatsappUrl: string}|null
     */
    #[Computed]
    public function cardLink(): ?array
    {
        $card = $this->card;

        if ($card === null) {
            return null;
        }

        $url = route('cards.show', $card);
        $message = __('app.customer_whatsapp', [
            'name' => $card->customer->name,
            'shop' => static::shop()->name,
            'url' => $url,
        ]);

        return [
            'url' => $url,
            'qrCode' => (new QRCode)->render($url),
            'whatsappUrl' => SupportContact::whatsapp($card->customer->phone, $message),
        ];
    }

    #[Computed]
    public function card(): ?LoyaltyCard
    {
        if ($this->cardId === null) {
            return null;
        }

        return static::shop()->loyaltyCards()
            ->with(['customer', 'loyaltyProgram', 'merchant'])
            ->find($this->cardId);
    }

    /**
     * The last operations on the open card, undone ones included.
     *
     * @return Collection<int, CardActivity>
     */
    #[Computed]
    public function activities(): Collection
    {
        return $this->card?->activities()->with('user')->latest('id')->limit(5)->get() ?? collect();
    }

    /**
     * The operation the undo button works on, or null when there is nothing this person may undo.
     */
    public function undoableId(): ?int
    {
        $card = $this->card;
        $latest = $card?->activities()->counted()->latest('id')->first();

        return $latest !== null && ReverseCardActivity::allowed($latest, $card, static::staff()) ? $latest->id : null;
    }

    /**
     * Offers the open card gets on this visit.
     *
     * @return Collection<int, Offer>
     */
    public function offers(): Collection
    {
        return $this->card === null ? collect() : StampOffers::applying($this->card, static::shop(), now());
    }

    /**
     * The shop's last operations, shown while no card is open.
     *
     * @return Collection<int, CardActivity>
     */
    #[Computed]
    public function recentActivities(): Collection
    {
        return static::shop()->cardActivities()
            ->with(['loyaltyCard.customer', 'user'])
            ->latest('id')
            ->limit(6)
            ->get();
    }

    protected function open(LoyaltyCard $card): void
    {
        $this->reset('search', 'showCardLink', 'unknownPhone', 'quantity', 'orderNumber', 'orderNote');
        $this->resetErrorBag();
        $this->cardId = $card->id;
        unset($this->card, $this->activities, $this->cardLink);
        $this->dispatch('card-opened');
    }

    protected function refreshCard(): void
    {
        $this->quantity = 1;
        unset($this->card, $this->activities, $this->recentActivities);
    }

    /**
     * A card or phone search is cheap for a cashier, but not for a script trying many numbers.
     */
    protected function withinLookupLimit(): bool
    {
        $key = 'lookup:'.static::staff()->id;

        if (RateLimiter::tooManyAttempts($key, self::LOOKUPS_PER_MINUTE)) {
            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }
}
