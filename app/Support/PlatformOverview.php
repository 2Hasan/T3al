<?php

namespace App\Support;

use App\Enums\MerchantStatus;
use App\Models\Merchant;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The platform owner's figures: money collected, what active shops pay each month, and
 * the shops that need a call. Amounts are added in fils so no dinar is lost to rounding.
 */
final class PlatformOverview
{
    private const MONTHS = 6;

    /**
     * What active shops pay each month at their plan's price.
     */
    public static function monthlyIncome(): string
    {
        $shops = Merchant::query()->where('status', MerchantStatus::Active)->with('plan')->withCount('branches')->get();

        return self::sum($shops->map(fn (Merchant $shop): string => $shop->monthlyAmount($shop->branches_count)));
    }

    /**
     * Payments received in a calendar month. Zero months back is the current one.
     */
    public static function collected(int $monthsBack = 0): string
    {
        $month = self::month($monthsBack);

        return self::sum(Payment::query()
            ->whereDate('paid_on', '>=', $month->toDateString())
            ->whereDate('paid_on', '<', $month->addMonth()->toDateString())
            ->pluck('amount'));
    }

    /**
     * Payments received in each of the last months, oldest first, for the chart.
     *
     * @return array<int, array{label: string, title: string, value: float}>
     */
    public static function collectedByMonth(): array
    {
        return collect(range(self::MONTHS - 1, 0))
            ->map(function (int $monthsBack): array {
                $month = self::month($monthsBack)->locale(app()->getLocale());

                return [
                    'label' => $month->isoFormat('MMM'),
                    'title' => $month->isoFormat('MMMM YYYY'),
                    'value' => (float) self::collected($monthsBack),
                ];
            })
            ->all();
    }

    /**
     * @return array{total: int, active: int, trial: int, suspended: int, new: int}
     */
    public static function shops(): array
    {
        $byStatus = Merchant::query()->selectRaw('status, count(*) as shops')->groupBy('status')->toBase()->pluck('shops', 'status');

        return [
            'total' => (int) $byStatus->sum(),
            'active' => (int) $byStatus->get(MerchantStatus::Active->value, 0),
            'trial' => (int) $byStatus->get(MerchantStatus::Trial->value, 0),
            'suspended' => (int) $byStatus->get(MerchantStatus::Suspended->value, 0),
            'new' => Merchant::query()->where('created_at', '>=', self::month(0)->utc())->count(),
        ];
    }

    /**
     * Shops whose trial or paid period ends soon, the most urgent first.
     *
     * @return Collection<int, Merchant>
     */
    public static function endingSoon(): Collection
    {
        return Merchant::query()
            ->endingWithin(Merchant::ENDING_SOON_DAYS)
            ->with('plan')
            ->withCount('branches')
            ->get()
            ->sortBy(fn (Merchant $shop) => $shop->periodEndsAt())
            ->values();
    }

    private static function month(int $monthsBack): CarbonImmutable
    {
        return CarbonImmutable::now(config('t3al.timezone'))->startOfMonth()->subMonthsNoOverflow($monthsBack);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, string>  $amounts
     */
    private static function sum(\Illuminate\Support\Collection $amounts): string
    {
        $fils = $amounts->sum(fn (string $amount): int => (int) round((float) $amount * 1000));

        return number_format($fils / 1000, 3, '.', '');
    }
}
