<?php

namespace App\Support;

use App\Enums\CardActivityType;
use App\Enums\OrderStatus;
use App\Models\CardActivity;
use App\Models\LoyaltyCard;
use App\Models\Merchant;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Numbers for the shop's analytics page, all in the shop's own time. Everything is read
 * from card activity, so the figures match what the till recorded. Undone operations are
 * left out.
 */
class ShopAnalytics
{
    /** The periods the owner can choose, in days. */
    public const PERIODS = [7, 30, 90];

    public const DEFAULT_PERIOD = 30;

    /** Longer periods are drawn by week, so the columns stay readable. */
    private const MAX_DAILY_COLUMNS = 31;

    private const TOP_CUSTOMERS = 5;

    /** A good customer who has not come for this many days is worth a message. */
    public const ABSENT_DAYS = 30;

    /**
     * @return array{
     *     totals: array<string, int>, previous: array<string, int>, returning_rate: int, by_week: bool,
     *     timeline: array<int, array{label: string, title: string, value: int}>,
     *     weekdays: array<int, array{label: string, title: string, value: float}>,
     *     hours: array<int, array{label: string, title: string, value: int}>,
     *     top_customers: Collection<int, array{card: LoyaltyCard, visits: int, stamps: int}>,
     *     absent_customers: Collection<int, LoyaltyCard>
     * }
     */
    public static function for(Merchant $shop, int $days = self::DEFAULT_PERIOD): array
    {
        $today = CarbonImmutable::now($shop->timezone)->startOfDay();
        $from = $today->subDays($days - 1);
        $until = $today->addDay();

        $visits = CardActivity::query()
            ->counted()
            ->where('merchant_id', $shop->id)
            ->where('type', CardActivityType::Stamp)
            ->whereBetween('created_at', [$from->utc(), $until->utc()])
            ->get(['loyalty_card_id', 'quantity', 'created_at'])
            ->map(fn (CardActivity $visit): array => [
                'card' => $visit->loyalty_card_id,
                'stamps' => $visit->quantity,
                'at' => CarbonImmutable::instance($visit->created_at)->setTimezone($shop->timezone),
            ]);

        $byWeek = $days > self::MAX_DAILY_COLUMNS;

        return [
            'totals' => self::totals($shop, $from, $until),
            'previous' => self::totals($shop, $from->subDays($days), $from),
            'returning_rate' => self::returningRate($shop, $visits->pluck('card')->unique()),
            'by_week' => $byWeek,
            'timeline' => $byWeek ? self::weeks($visits, $from, $today) : self::days($visits, $from, $today),
            'weekdays' => self::weekdays($visits, $from, $days),
            'hours' => self::hours($visits),
            'top_customers' => self::topCustomers($shop, $visits),
            'absent_customers' => self::absentCustomers($shop),
        ];
    }

    /**
     * Stamps on each of the last seven days, for the dashboard.
     *
     * @return array{rows: array<int, array{label: string, title: string, value: int}>, total: int, previous: int}
     */
    public static function week(Merchant $shop): array
    {
        $stamps = CardActivity::query()
            ->select(['quantity', 'created_at'])
            ->counted()
            ->where('merchant_id', $shop->id)
            ->where('type', CardActivityType::Stamp);

        return self::lastSevenDays($shop, $stamps, fn (CardActivity $visit): int => $visit->quantity);
    }

    /**
     * Orders on each of the last seven days, for a shop that does not use cards.
     *
     * @return array{rows: array<int, array{label: string, title: string, value: int}>, total: int, previous: int}
     */
    public static function weekOfOrders(Merchant $shop): array
    {
        $orders = Order::query()
            ->select('created_at')
            ->where('merchant_id', $shop->id)
            ->where('status', '!=', OrderStatus::Cancelled);

        return self::lastSevenDays($shop, $orders, fn (Order $order): int => 1);
    }

    /**
     * The last seven days one by one, and the total of the seven before them.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(TModel): int  $amount
     * @return array{rows: array<int, array{label: string, title: string, value: int}>, total: int, previous: int}
     */
    private static function lastSevenDays(Merchant $shop, Builder $query, Closure $amount): array
    {
        $today = CarbonImmutable::now($shop->timezone)->startOfDay();
        $from = $today->subDays(6);

        [$week, $before] = $query
            ->where('created_at', '>=', $from->subDays(7)->utc())
            ->where('created_at', '<', $today->addDay()->utc())
            ->get()
            ->map(fn (Model $record): array => [
                'stamps' => $amount($record),
                'at' => CarbonImmutable::instance($record->created_at)->setTimezone($shop->timezone),
            ])
            ->partition(fn (array $row): bool => $row['at']->gte($from));

        return [
            'rows' => self::days($week, $from, $today, weekdayNames: true),
            'total' => (int) $week->sum('stamps'),
            'previous' => (int) $before->sum('stamps'),
        ];
    }

    /**
     * @return array{stamps: int, visits: int, active_customers: int, new_customers: int, redemptions: int}
     */
    private static function totals(Merchant $shop, CarbonInterface $from, CarbonInterface $until): array
    {
        $activities = fn (CardActivityType $type) => CardActivity::query()
            ->counted()
            ->where('merchant_id', $shop->id)
            ->where('type', $type)
            ->where('created_at', '>=', $from->copy()->utc())
            ->where('created_at', '<', $until->copy()->utc());

        return [
            'stamps' => (int) $activities(CardActivityType::Stamp)->sum('quantity'),
            'visits' => $activities(CardActivityType::Stamp)->count(),
            'active_customers' => $activities(CardActivityType::Stamp)->distinct()->count('loyalty_card_id'),
            'new_customers' => $shop->loyaltyCards()
                ->where('created_at', '>=', $from->copy()->utc())
                ->where('created_at', '<', $until->copy()->utc())
                ->count(),
            'redemptions' => $activities(CardActivityType::Redeem)->count(),
        ];
    }

    /**
     * Of the customers who came in this period, the share who have visited more than once.
     *
     * @param  Collection<int, int>  $cards
     */
    private static function returningRate(Merchant $shop, Collection $cards): int
    {
        if ($cards->isEmpty()) {
            return 0;
        }

        $returning = CardActivity::query()
            ->counted()
            ->where('merchant_id', $shop->id)
            ->where('type', CardActivityType::Stamp)
            ->whereIn('loyalty_card_id', $cards)
            ->groupBy('loyalty_card_id')
            ->havingRaw('count(*) >= 2')
            ->pluck('loyalty_card_id')
            ->count();

        return (int) round($returning / $cards->count() * 100);
    }

    /**
     * @param  Collection<int, array{stamps: int, at: CarbonImmutable}>  $visits
     * @return array<int, array{label: string, title: string, value: int}>
     */
    private static function days(Collection $visits, CarbonImmutable $from, CarbonImmutable $today, bool $weekdayNames = false): array
    {
        $totals = $visits->groupBy(fn (array $visit): string => $visit['at']->toDateString())->map->sum('stamps');
        $rows = [];

        for ($day = $from; $day->lte($today); $day = $day->addDay()) {
            $local = $day->locale(app()->getLocale());

            $rows[] = [
                'label' => $weekdayNames ? $local->isoFormat('ddd') : $local->isoFormat('D MMM'),
                'title' => $local->isoFormat('dddd D MMMM'),
                'value' => (int) $totals->get($day->toDateString(), 0),
            ];
        }

        return $rows;
    }

    /**
     * Seven-day blocks counted back from today, so the last column is always a full week.
     *
     * @param  Collection<int, array{stamps: int, at: CarbonImmutable}>  $visits
     * @return array<int, array{label: string, title: string, value: int}>
     */
    private static function weeks(Collection $visits, CarbonImmutable $from, CarbonImmutable $today): array
    {
        $rows = [];

        for ($end = $today; $end->gte($from); $end = $end->subDays(7)) {
            $start = $end->subDays(6)->max($from);

            $rows[] = [
                'label' => $start->locale(app()->getLocale())->isoFormat('D MMM'),
                'title' => __('app.date_range', [
                    'from' => $start->locale(app()->getLocale())->isoFormat('D MMMM'),
                    'to' => $end->locale(app()->getLocale())->isoFormat('D MMMM'),
                ]),
                'value' => (int) $visits
                    ->filter(fn (array $visit): bool => $visit['at']->gte($start) && $visit['at']->lt($end->addDay()))
                    ->sum('stamps'),
            ];
        }

        return array_reverse($rows);
    }

    /**
     * Average visits for each day of the week. An average is used because a 30-day period
     * holds five of some weekdays and four of others.
     *
     * @param  Collection<int, array{at: CarbonImmutable}>  $visits
     * @return array<int, array{label: string, title: string, value: float}>
     */
    private static function weekdays(Collection $visits, CarbonImmutable $from, int $days): array
    {
        $visitsPerDay = $visits->countBy(fn (array $visit): int => $visit['at']->dayOfWeek);
        $occurrences = collect(range(0, $days - 1))->countBy(fn (int $offset): int => $from->addDays($offset)->dayOfWeek);
        $sunday = $from->startOfWeek(CarbonInterface::SUNDAY)->locale(app()->getLocale());

        return collect(range(0, 6))
            ->map(function (int $day) use ($visitsPerDay, $occurrences, $sunday): array {
                $date = $sunday->addDays($day);

                return [
                    'label' => $date->isoFormat('ddd'),
                    'title' => $date->isoFormat('dddd'),
                    'value' => round($visitsPerDay->get($day, 0) / max(1, $occurrences->get($day, 0)), 1),
                ];
            })
            ->all();
    }

    /**
     * Visits by hour, from the first busy hour to the last one.
     *
     * @param  Collection<int, array{at: CarbonImmutable}>  $visits
     * @return array<int, array{label: string, title: string, value: int}>
     */
    private static function hours(Collection $visits): array
    {
        if ($visits->isEmpty()) {
            return [];
        }

        $perHour = $visits->countBy(fn (array $visit): int => $visit['at']->hour);

        return collect(range($perHour->keys()->min(), $perHour->keys()->max()))
            ->map(function (int $hour) use ($perHour): array {
                $time = CarbonImmutable::createFromTime($hour)->locale(app()->getLocale());

                return [
                    'label' => $time->isoFormat('h A'),
                    'title' => $time->isoFormat('h:mm A'),
                    'value' => (int) $perHour->get($hour, 0),
                ];
            })
            ->all();
    }

    /**
     * @param  Collection<int, array{card: int, stamps: int}>  $visits
     * @return Collection<int, array{card: LoyaltyCard, visits: int, stamps: int}>
     */
    private static function topCustomers(Merchant $shop, Collection $visits): Collection
    {
        $top = $visits
            ->groupBy('card')
            ->map(fn (Collection $own): array => ['visits' => $own->count(), 'stamps' => (int) $own->sum('stamps')])
            ->sortBy([['visits', 'desc'], ['stamps', 'desc']])
            ->take(self::TOP_CUSTOMERS);

        $cards = $shop->loyaltyCards()->with('customer')->whereKey($top->keys())->get()->keyBy('id');

        return $top
            ->filter(fn (array $row, int $card): bool => $cards->has($card))
            ->map(fn (array $row, int $card): array => ['card' => $cards->get($card), ...$row])
            ->values();
    }

    /**
     * The customers who collected the most and then stopped coming.
     *
     * @return Collection<int, LoyaltyCard>
     */
    private static function absentCustomers(Merchant $shop): Collection
    {
        return $shop->loyaltyCards()
            ->with(['customer', 'loyaltyProgram'])
            ->where('last_visit_at', '<', now()->subDays(self::ABSENT_DAYS))
            ->orderByDesc('lifetime_stamps')
            ->orderBy('id')
            ->limit(self::TOP_CUSTOMERS)
            ->get();
    }
}
