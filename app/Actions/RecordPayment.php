<?php

namespace App\Actions;

use App\Enums\MerchantStatus;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Records a bank transfer and extends the shop's paid period. A renewal starts where the
 * current period ends, trial included, so paying early never loses days.
 */
class RecordPayment
{
    public function handle(
        Merchant $merchant,
        int $months,
        string $amount,
        CarbonInterface $paidOn,
        ?string $reference,
        ?string $note,
        ?User $recordedBy,
    ): Payment {
        return DB::transaction(function () use ($merchant, $months, $amount, $paidOn, $reference, $note, $recordedBy): Payment {
            $payment = Payment::query()->create([
                'merchant_id' => $merchant->id,
                'plan_id' => $merchant->plan_id,
                'amount' => $amount,
                'months' => $months,
                'reference' => $reference,
                'paid_on' => $paidOn,
                'note' => $note,
                'recorded_by' => $recordedBy?->id,
            ]);

            $currentEnd = $merchant->status === MerchantStatus::Trial
                ? $merchant->trial_ends_at
                : $merchant->paid_until;
            $start = $currentEnd?->isFuture() ? $currentEnd : now();

            $merchant->update([
                // Months are counted on the shop's calendar, which can be a day ahead of the server's.
                'paid_until' => $start->copy()->setTimezone($merchant->timezone)->addMonthsNoOverflow($months)->utc(),
                'status' => MerchantStatus::Active,
            ]);

            return $payment;
        });
    }
}
