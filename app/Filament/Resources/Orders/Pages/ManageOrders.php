<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Actions\MarkOrderReady;
use App\Actions\PlaceOrder;
use App\Enums\OrderNotice;
use App\Enums\OrderStatus;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Merchant;
use App\Models\Order;
use App\Support\BahrainPhone;
use App\Support\CardFinder;
use App\Support\Digits;
use App\Support\SupportContact;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The orders board: being prepared, ready to collect, and collected today.
 */
class ManageOrders extends Page
{
    use InteractsWithShop;

    /** An order in preparation for longer than this is shown as late. */
    public const LATE_AFTER_MINUTES = 25;

    /** A lane draws this many orders. The number above it always counts them all. */
    private const MAX_PER_LANE = 60;

    private const MAX_COLLECTED = 20;

    protected static string $resource = OrderResource::class;

    protected string $view = 'filament.resources.orders.board';

    public string $orderNumber = '';

    public string $orderLookup = '';

    public string $orderNote = '';

    /** Whether the lanes also show the open orders that did not move for hours. */
    public bool $showOldOrders = false;

    /** Open orders when the board was last read, to notice when the number in the menu is old. */
    #[Locked]
    public int $openOrders = 0;

    public function mount(): void
    {
        $this->openOrders = $this->countOpenOrders();
    }

    public function getTitle(): string
    {
        return __('app.orders');
    }

    public function getSubheading(): string
    {
        return __('app.orders_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('display')
                ->label(__('app.order_display'))
                ->icon(Heroicon::OutlinedTv)
                ->color('gray')
                ->url(fn (): string => static::shop()->displayUrl(), shouldOpenInNewTab: true),
        ];
    }

    /**
     * @return array{preparing: Collection<int, Order>, ready: Collection<int, Order>, collected: Collection<int, Order>}
     */
    #[Computed]
    public function lanes(): array
    {
        $newest = fn (OrderStatus $status, string $column, int $limit = self::MAX_PER_LANE): Collection => $this->lane($status)
            ->with(['loyaltyCard' => fn ($card) => $card->with('customer')->withCount(['pushSubscriptions', 'notifiedPasses'])])
            ->latest($column)
            ->limit($limit)
            ->get();

        return [
            // The order that waited longest is prepared first.
            'preparing' => $newest(OrderStatus::Preparing, 'id')->reverse()->values(),
            'ready' => $newest(OrderStatus::Ready, 'ready_at'),
            'collected' => $newest(OrderStatus::Collected, 'collected_at', self::MAX_COLLECTED),
        ];
    }

    /**
     * How many orders each lane holds. A long lane draws only its newest ones.
     *
     * @return array{preparing: int, ready: int, collected: int}
     */
    #[Computed]
    public function laneCounts(): array
    {
        return [
            'preparing' => $this->lane(OrderStatus::Preparing)->count(),
            'ready' => $this->lane(OrderStatus::Ready)->count(),
            'collected' => $this->lane(OrderStatus::Collected)->count(),
        ];
    }

    /**
     * Orders that nobody closed for hours, mostly from the day before.
     */
    #[Computed]
    public function oldOrders(): int
    {
        return static::shop()->orders()->forgotten()->count();
    }

    /**
     * @return HasMany<Order, Merchant>
     */
    protected function lane(OrderStatus $status): HasMany
    {
        $orders = static::shop()->orders()->where('status', $status);

        if ($status === OrderStatus::Collected) {
            return $orders->where('collected_at', '>=', now(static::shop()->timezone)->startOfDay()->utc());
        }

        return $this->showOldOrders ? $orders : $orders->current();
    }

    /**
     * What was typed stays in the form until the order is saved.
     */
    public function submitOrder(PlaceOrder $placeOrder): void
    {
        abort_unless(OrderResource::canAccess(), 403);

        $this->orderNumber = Digits::latin($this->orderNumber);

        $data = $this->validate([
            'orderNumber' => PlaceOrder::numberRules(),
            'orderLookup' => ['nullable', 'string', 'max:300'],
            'orderNote' => PlaceOrder::noteRules(),
        ], attributes: [
            'orderNumber' => __('app.order_number'),
            'orderLookup' => __('app.order_lookup'),
            'orderNote' => __('app.order_note'),
        ]);

        $card = null;

        if (filled($data['orderLookup'])) {
            $card = CardFinder::find(static::shop(), $data['orderLookup']);

            if ($card === null) {
                $this->addError('orderLookup', BahrainPhone::isValid($data['orderLookup'])
                    ? __('app.phone_not_registered')
                    : __('app.card_not_found'));

                return;
            }
        }

        $order = $placeOrder->handle(static::shop(), $card, (int) $data['orderNumber'], $data['orderNote'], static::staff());

        $this->reset('orderNumber', 'orderLookup', 'orderNote');
        $this->refreshLanes();

        Notification::make()->title(__('app.order_created_number', ['number' => $order->number]))->success()->send();
    }

    public function markReady(int $orderId, MarkOrderReady $markOrderReady): void
    {
        $order = $this->orderFor($orderId);

        // Two people can press at once; the customer must be told only once.
        if ($order->status !== OrderStatus::Preparing) {
            $this->refreshLanes();

            return;
        }

        $notice = $markOrderReady->handle($order);
        $this->refreshLanes();
        $this->announceReady($order, $notice);
    }

    public function markCollected(int $orderId): void
    {
        $order = $this->orderFor($orderId);

        if ($order->status === OrderStatus::Ready) {
            $order->markCollected();
        }

        $this->refreshLanes();
    }

    public function stepBack(int $orderId): void
    {
        $this->orderFor($orderId)->stepBack();
        $this->refreshLanes();
    }

    public function cancelOrderAction(): Action
    {
        return Action::make('cancelOrder')
            ->label(__('app.order_cancel'))
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => __('app.order_cancel_heading', ['number' => $this->orderFor((int) $arguments['order'])->number]))
            ->modalDescription(__('app.order_cancel_help'))
            ->modalSubmitActionLabel(__('app.order_cancel_submit'))
            ->modalCancelActionLabel(__('app.order_keep'))
            ->action(function (array $arguments): void {
                $order = $this->orderFor((int) $arguments['order']);

                if (in_array($order->status, [OrderStatus::Preparing, OrderStatus::Ready], true)) {
                    $order->cancel();
                }

                $this->refreshLanes();
            });
    }

    /**
     * Closes what was left open, so the board starts the day empty. The orders count as
     * collected at the time they were ready, not now, and no customer is told.
     */
    public function closeOldOrdersAction(): Action
    {
        return Action::make('closeOldOrders')
            ->label(__('app.close_old_orders'))
            ->requiresConfirmation()
            ->modalHeading(__('app.close_old_orders_heading'))
            ->modalDescription(__('app.close_old_orders_help'))
            ->modalSubmitActionLabel(__('app.close_old_orders'))
            ->action(function (): void {
                abort_unless(OrderResource::canAccess(), 403);

                $closed = static::shop()->orders()->forgotten()->update([
                    'status' => OrderStatus::Collected,
                    'collected_at' => DB::raw('coalesce(ready_at, created_at)'),
                ]);

                $this->reset('showOldOrders');
                $this->refreshLanes();
                Notification::make()->title(trans_choice('app.old_orders_closed', $closed, ['count' => $closed]))->success()->send();
            });
    }

    /**
     * Tells the cashier whether the customer's phone is being notified. Unless it rings right
     * away, a WhatsApp message is one tap away.
     */
    protected function announceReady(Order $order, OrderNotice $notice): void
    {
        $notification = Notification::make()
            ->title(__('app.order_ready_number', ['number' => $order->number]))
            ->success();

        $customer = $order->loyaltyCard?->customer;

        if ($customer !== null) {
            $notification->body($notice->label());
        }

        if ($customer !== null && $notice !== OrderNotice::Phone) {
            $notification->persistent()->actions([
                Action::make('whatsapp')
                    ->label(__('app.send_whatsapp'))
                    ->button()
                    ->close()
                    ->url(SupportContact::whatsapp($customer->phone, __('app.order_ready_whatsapp', [
                        'name' => $customer->name,
                        'number' => $order->number,
                        'shop' => static::shop()->name,
                    ])), shouldOpenInNewTab: true),
            ]);
        }

        $notification->send();
    }

    /**
     * Reads the board again, after a change here or on another device.
     */
    public function refreshLanes(): void
    {
        unset($this->lanes, $this->laneCounts, $this->oldOrders);

        if ($this->openOrders !== $openOrders = $this->countOpenOrders()) {
            $this->openOrders = $openOrders;
            $this->dispatch('refresh-sidebar');
        }
    }

    protected function countOpenOrders(): int
    {
        return static::shop()->orders()->current()->count();
    }

    protected function orderFor(int $orderId): Order
    {
        abort_unless(OrderResource::canAccess(), 403);

        return static::shop()->orders()->findOrFail($orderId);
    }
}
