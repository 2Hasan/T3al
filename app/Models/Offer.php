<?php

namespace App\Models;

use App\Enums\OfferType;
use Carbon\CarbonInterface;
use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A smart offer the shop turns on. Offers are applied automatically at the till
 * when a stamp is added. Requires the smart_offers feature in the shop's plan.
 */
#[Fillable(['merchant_id', 'name', 'type', 'multiplier', 'weekdays', 'inactive_days', 'bonus_stamps', 'is_active'])]
class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OfferType::class,
            'multiplier' => 'integer',
            'weekdays' => 'array',
            'inactive_days' => 'integer',
            'bonus_stamps' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Merchant, $this>
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * Whether a multiplier runs on this day of the week (0 is Sunday). No chosen days means every day.
     */
    public function runsOn(int $dayOfWeek): bool
    {
        return empty($this->weekdays) || in_array($dayOfWeek, array_map('intval', $this->weekdays), true);
    }

    /**
     * The offer in one plain sentence, for the shop and for the customer.
     */
    public function summary(): string
    {
        return match ($this->type) {
            OfferType::Multiplier => empty($this->weekdays)
                ? __('app.offer_summary_multiplier_daily', ['stamps' => __('app.multiplier_'.$this->multiplier)])
                : __('app.offer_summary_multiplier_days', ['stamps' => __('app.multiplier_'.$this->multiplier), 'days' => $this->weekdayNames()]),
            OfferType::WinBack => __('app.offer_summary_win_back', ['stamps' => $this->bonusLabel(), 'days' => $this->inactive_days]),
            OfferType::Birthday => __('app.offer_summary_birthday', ['stamps' => $this->bonusLabel()]),
        };
    }

    private function bonusLabel(): string
    {
        return trans_choice('app.stamps_count', $this->bonus_stamps, ['count' => $this->bonus_stamps]);
    }

    private function weekdayNames(): string
    {
        $sunday = now()->startOfWeek(CarbonInterface::SUNDAY)->locale(app()->getLocale());

        return collect($this->weekdays)
            ->map(fn (mixed $day): int => (int) $day)
            ->sort()
            ->map(fn (int $day): string => $sunday->copy()->addDays($day)->isoFormat('dddd'))
            ->join(__('app.list_separator'), __('app.list_last_separator'));
    }
}
