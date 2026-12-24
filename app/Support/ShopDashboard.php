<?php

namespace App\Support;

use App\Enums\CardActivityType;
use App\Enums\OrderStatus;
use App\Filament\Pages\ScanCard;
use App\Filament\Pages\Team;
use App\Filament\Pages\Tenancy\EditShop;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\CardActivity;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the shop's home page shows: today's figures, things that need a look, and the
 * first steps for a new shop.
 */
final class ShopDashboard
{
    /** Orders being prepared for longer than this are worth a look. */
    private const SLOW_ORDER_MINUTES = 25;

    private const ABSENT_DAYS = 30;

    private const RECENT = 5;

    public function __construct(private Merchant $shop, private User $user) {}

    /**
     * A shop on its first days: nothing stamped and nothing ordered yet, so there are no
     * figures to show.
     */
    public function isNew(): bool
    {
        return ! $this->shop->cardActivities()->exists() && ! $this->shop->orders()->exists();
    }

    /**
     * The figures of the tools in the shop's plan.
     *
     * @return array<int, array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}>
     */
    public function figures(): array
    {
        $hasCards = $this->shop->hasFeature('loyalty_cards');
        $hasOrders = $this->shop->hasFeature('order_queue');

        return match (true) {
            $hasCards && $hasOrders => [...$this->cardFigures(), $this->openOrders()],
            $hasCards => [...$this->cardFigures(), $this->visitsThisMonth()],
            $hasOrders => $this->orderFigures(),
            default => [],
        };
    }

    /**
     * The last seven days: stamps, or orders in a shop that does not use cards. Nothing at all
     * after two weeks without one, because that would be an empty chart.
     *
     * @return array{title: string, unit: string, isStamps: bool, rows: array<int, array{label: string, title: string, value: int}>, total: int, previous: int}|null
     */
    public function week(): ?array
    {
        $hasCards = $this->shop->hasFeature('loyalty_cards');
        $hasOrders = $this->shop->hasFeature('order_queue');

        $week = match (true) {
            $hasCards && (! $hasOrders || $this->shop->cardActivities()->exists()) => [
                'title' => __('app.stamps_this_week'),
                'unit' => __('app.stamp_unit'),
                'isStamps' => true,
                ...ShopAnalytics::week($this->shop),
            ],
            $hasOrders => [
                'title' => __('app.orders_this_week'),
                'unit' => __('app.order_unit'),
                'isStamps' => false,
                ...ShopAnalytics::weekOfOrders($this->shop),
            ],
            default => null,
        };

        return $week !== null && $week['total'] + $week['previous'] > 0 ? $week : null;
    }

    /**
     * @return array<int, array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}>
     */
    private function cardFigures(): array
    {
        $today = $this->startOfToday();
        $yesterday = $today->copy()->subDay();
        $stampsToday = (int) $this->stamps()->where('created_at', '>=', $today)->sum('quantity');
        $stampsYesterday = (int) $this->stamps()->where('created_at', '>=', $yesterday)->where('created_at', '<', $today)->sum('quantity');
        $newThisWeek = $this->shop->loyaltyCards()->where('created_at', '>=', $today->copy()->subDays(6))->count();

        return [
            [
                'label' => __('app.stamps_today'),
                'value' => number_format($stampsToday),
                'hint' => __('app.yesterday_count', ['count' => number_format($stampsYesterday)]),
                'icon' => 'heroicon-o-check-badge',
                'tone' => 'good',
                'href' => null,
            ],
            [
                'label' => __('app.customers'),
                'value' => number_format($this->shop->loyaltyCards()->count()),
                'hint' => $newThisWeek > 0 ? __('app.new_this_week', ['count' => number_format($newThisWeek)]) : __('app.none_new_this_week'),
                'icon' => 'heroicon-o-users',
                'tone' => 'info',
                'href' => LoyaltyCardResource::canAccess() ? LoyaltyCardResource::getUrl() : null,
            ],
            [
                'label' => __('app.rewards_waiting'),
                'value' => number_format((int) $this->shop->loyaltyCards()->sum('rewards_available')),
                'hint' => __('app.rewards_redeemed_month_count', ['count' => number_format($this->redeemedThisMonth())]),
                'icon' => 'heroicon-o-gift',
                'tone' => 'warn',
                'href' => null,
            ],
        ];
    }

    /**
     * @return array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}
     */
    private function visitsThisMonth(): array
    {
        $month = $this->startOfMonth();
        $lastMonth = $this->stamps()->where('created_at', '>=', $this->startOfMonth(1))->where('created_at', '<', $month)->count();

        return [
            'label' => __('app.visits_this_month'),
            'value' => number_format($this->stamps()->where('created_at', '>=', $month)->count()),
            'hint' => __('app.last_month_count', ['count' => number_format($lastMonth)]),
            'icon' => 'heroicon-o-arrow-path',
            'tone' => 'good',
            'href' => null,
        ];
    }

    /**
     * @return array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}
     */
    private function openOrders(): array
    {
        $ready = $this->orders(OrderStatus::Ready)->count();

        return [
            'label' => __('app.orders_open'),
            'value' => number_format($this->orders(OrderStatus::Preparing)->count() + $ready),
            'hint' => __('app.orders_ready_count', ['count' => number_format($ready)]),
            'icon' => 'heroicon-o-clipboard-document-list',
            'tone' => 'good',
            'href' => OrderResource::canAccess() ? OrderResource::getUrl() : null,
        ];
    }

    /**
     * @return array<int, array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}>
     */
    private function orderFigures(): array
    {
        $today = $this->startOfToday();
        $month = $this->startOfMonth();
        $placed = fn (CarbonInterface $from, ?CarbonInterface $until = null): int => $this->shop->orders()
            ->where('status', '!=', OrderStatus::Cancelled)
            ->where('created_at', '>=', $from)
            ->when($until !== null, fn (Builder $query): Builder => $query->where('created_at', '<', $until))
            ->count();
        $minutes = $this->averagePreparation();

        return [
            [
                'label' => __('app.orders_today'),
                'value' => number_format($placed($today)),
                'hint' => __('app.yesterday_count', ['count' => number_format($placed($today->copy()->subDay(), $today))]),
                'icon' => 'heroicon-o-shopping-bag',
                'tone' => 'info',
                'href' => null,
            ],
            $this->openOrders(),
            [
                'label' => __('app.preparation_time'),
                'value' => $minutes === null ? '—' : trans_choice('app.minutes_count', $minutes, ['count' => $minutes]),
                'hint' => __('app.last_7_days'),
                'icon' => 'heroicon-o-clock',
                'tone' => 'warn',
                'href' => null,
            ],
            [
                'label' => __('app.orders_this_month'),
                'value' => number_format($placed($month)),
                'hint' => __('app.last_month_count', ['count' => number_format($placed($this->startOfMonth(1), $month))]),
                'icon' => 'heroicon-o-calendar-days',
                'tone' => 'good',
                'href' => null,
            ],
        ];
    }

    /**
     * Minutes from placing an order until it was ready, on average over the last seven days.
     * An order that waited for most of a day was forgotten or meant for later.
     */
    private function averagePreparation(): ?int
    {
        $minutes = $this->shop->orders()
            ->whereNotNull('ready_at')
            ->where('created_at', '>=', $this->startOfToday()->copy()->subDays(6))
            ->get(['created_at', 'ready_at'])
            ->map(fn (Order $order): float => $order->created_at->diffInMinutes($order->ready_at))
            ->filter(fn (float $minutes): bool => $minutes < Order::CURRENT_HOURS * 60)
            ->avg();

        return $minutes === null ? null : (int) round($minutes);
    }

    /**
     * Things worth acting on now. Empty when all is well.
     *
     * @return array<int, array{text: string, url: string, icon: string, tone: string}>
     */
    public function attention(): array
    {
        $items = [];

        if (OrderResource::canAccess()) {
            $slow = $this->orders(OrderStatus::Preparing)->where('created_at', '<=', now()->subMinutes(self::SLOW_ORDER_MINUTES))->count();

            if ($slow > 0) {
                $items[] = [
                    'text' => trans_choice('app.attention_slow_orders', $slow, ['count' => $slow, 'minutes' => self::SLOW_ORDER_MINUTES]),
                    'url' => OrderResource::getUrl(),
                    'icon' => 'heroicon-o-clock',
                    'tone' => 'warn',
                ];
            }
        }

        if (LoyaltyCardResource::canAccess()) {
            $withReward = $this->shop->loyaltyCards()->where('rewards_available', '>', 0)->count();
            $absent = $this->shop->loyaltyCards()->where('last_visit_at', '<', now()->subDays(self::ABSENT_DAYS))->count();

            if ($withReward > 0) {
                $items[] = [
                    'text' => trans_choice('app.attention_rewards', $withReward, ['count' => $withReward]),
                    'url' => LoyaltyCardResource::getUrl('index', ['filters' => ['has_reward' => ['isActive' => true]]]),
                    'icon' => 'heroicon-o-gift',
                    'tone' => 'good',
                ];
            }

            if ($absent > 0) {
                $items[] = [
                    'text' => trans_choice('app.attention_absent', $absent, ['count' => $absent, 'days' => self::ABSENT_DAYS]),
                    'url' => LoyaltyCardResource::getUrl('index', ['filters' => ['inactive' => ['isActive' => true]]]),
                    'icon' => 'heroicon-o-user-minus',
                    'tone' => 'info',
                ];
            }
        }

        return $items;
    }

    /**
     * The first steps for a new shop, in the order that makes sense. Empty once they are all
     * done, or when the owner put them away.
     *
     * @return array<int, array{label: string, text: string, url: string, done: bool}>
     */
    public function firstSteps(): array
    {
        if ($this->shop->first_steps_hidden_at !== null) {
            return [];
        }

        $steps = [
            [
                'label' => __('app.step_logo'),
                'text' => __('app.step_logo_text'),
                'url' => EditShop::getUrl(),
                'done' => $this->shop->logo_path !== null,
            ],
        ];

        if (LoyaltyProgramResource::canAccess()) {
            $steps[] = [
                'label' => __('app.step_card'),
                'text' => __('app.step_card_text'),
                'url' => LoyaltyProgramResource::getUrl(),
                'done' => $this->shop->loyaltyPrograms()->whereColumn('updated_at', '>', 'created_at')->exists(),
            ];
        }

        if (ScanCard::canAccess()) {
            $steps[] = [
                'label' => __('app.step_customer'),
                'text' => __('app.step_customer_text'),
                'url' => ScanCard::getUrl(['action' => 'registerCustomer']),
                'done' => $this->shop->loyaltyCards()->exists(),
            ];
            $steps[] = [
                'label' => __('app.step_stamp'),
                'text' => __('app.step_stamp_text'),
                'url' => ScanCard::getUrl(),
                'done' => $this->shop->cardActivities()->exists(),
            ];
        }

        if (OrderResource::canAccess()) {
            $steps[] = [
                'label' => __('app.step_order'),
                'text' => __('app.step_order_text'),
                'url' => OrderResource::getUrl(),
                'done' => $this->shop->orders()->exists(),
            ];
        }

        if (Team::canAccess()) {
            $steps[] = [
                'label' => __('app.step_team'),
                'text' => __('app.step_team_text'),
                'url' => Team::getUrl(),
                'done' => $this->shop->users()->count() > 1 || $this->shop->invitations()->exists(),
            ];
        }

        return collect($steps)->every('done') ? [] : $steps;
    }

    /**
     * The latest operations: the whole shop for the owner, their own for a cashier.
     *
     * @return Collection<int, CardActivity>
     */
    public function recent(bool $ownOnly): Collection
    {
        return $this->shop->cardActivities()
            ->when($ownOnly, fn (Builder $query) => $query->where('user_id', $this->user->id))
            ->with(['loyaltyCard.customer', 'user'])
            ->latest('id')
            ->limit(self::RECENT)
            ->get();
    }

    /**
     * What this cashier did today, and the orders that are waiting.
     *
     * @return array<int, array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}>
     */
    public function staffFigures(): array
    {
        $hasOrders = $this->shop->hasFeature('order_queue');

        if (! $this->shop->hasFeature('loyalty_cards')) {
            return $hasOrders ? $this->ordersByStatus() : [];
        }

        $own = $this->shop->cardActivities()->counted()->where('user_id', $this->user->id)->where('created_at', '>=', $this->startOfToday());

        return [
            [
                'label' => __('app.my_stamps_today'),
                'value' => number_format((int) (clone $own)->where('type', CardActivityType::Stamp)->sum('quantity')),
                'hint' => null,
                'icon' => 'heroicon-o-check-badge',
                'tone' => 'good',
                'href' => null,
            ],
            [
                'label' => __('app.my_rewards_today'),
                'value' => number_format((clone $own)->where('type', CardActivityType::Redeem)->count()),
                'hint' => null,
                'icon' => 'heroicon-o-gift',
                'tone' => 'warn',
                'href' => null,
            ],
            ...($hasOrders ? [$this->openOrders()] : []),
        ];
    }

    /**
     * @return array<int, array{label: string, value: string, hint: ?string, icon: string, tone: string, href: ?string}>
     */
    private function ordersByStatus(): array
    {
        $url = OrderResource::canAccess() ? OrderResource::getUrl() : null;

        return [
            [
                'label' => OrderStatus::Preparing->label(),
                'value' => number_format($this->orders(OrderStatus::Preparing)->count()),
                'hint' => null,
                'icon' => 'heroicon-o-clock',
                'tone' => 'warn',
                'href' => $url,
            ],
            [
                'label' => OrderStatus::Ready->label(),
                'value' => number_format($this->orders(OrderStatus::Ready)->count()),
                'hint' => null,
                'icon' => 'heroicon-o-bell-alert',
                'tone' => 'good',
                'href' => $url,
            ],
        ];
    }

    private function redeemedThisMonth(): int
    {
        return $this->shop->cardActivities()
            ->counted()
            ->where('type', CardActivityType::Redeem)
            ->where('created_at', '>=', $this->startOfMonth())
            ->count();
    }

    /**
     * @return Builder<CardActivity>
     */
    private function stamps(): Builder
    {
        return CardActivity::query()->counted()->where('merchant_id', $this->shop->id)->where('type', CardActivityType::Stamp);
    }

    /**
     * @return Builder<Order>
     */
    private function orders(OrderStatus $status): Builder
    {
        return Order::query()->where('merchant_id', $this->shop->id)->where('status', $status)->current();
    }

    private function startOfToday(): CarbonInterface
    {
        return now($this->shop->timezone)->startOfDay()->utc();
    }

    private function startOfMonth(int $monthsAgo = 0): CarbonInterface
    {
        return now($this->shop->timezone)->startOfMonth()->subMonthsNoOverflow($monthsAgo)->utc();
    }
}
