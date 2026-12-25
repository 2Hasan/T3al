<?php

namespace App\Models;

use App\Actions\NotifyWalletOfOrder;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use function Illuminate\Support\defer;

/**
 * An order placed at the counter and linked to a customer's loyalty card. The
 * staff marks it ready; the customer collects it.
 */
#[Fillable(['merchant_id', 'loyalty_card_id', 'created_by', 'number', 'note', 'status', 'ready_at', 'collected_at'])]
class Order extends Model
{
    use HasFactory;

    /**
     * An open order that has not moved for this long was most likely handed over and never
     * closed. It leaves every screen, and the orders board offers to close it.
     */
    public const CURRENT_HOURS = 12;

    /**
     * An order that is not waiting any more leaves the customer's wallet card, after the page has
     * answered.
     */
    protected static function booted(): void
    {
        static::updated(function (Order $order): void {
            if ($order->wasChanged('status') && $order->getOriginal('status') === OrderStatus::Ready) {
                defer(fn () => app(NotifyWalletOfOrder::class)->withdraw($order));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => OrderStatus::class,
            'ready_at' => 'datetime',
            'collected_at' => 'datetime',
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
     * @return BelongsTo<LoyaltyCard, $this>
     */
    public function loyaltyCard(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Orders on their way now: open, and placed or made ready in the last hours.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->open()->whereRaw('coalesce(ready_at, created_at) >= ?', [now()->subHours(self::CURRENT_HOURS)]);
    }

    /**
     * Orders nobody closed.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeForgotten(Builder $query): Builder
    {
        return $query->open()->whereRaw('coalesce(ready_at, created_at) < ?', [now()->subHours(self::CURRENT_HOURS)]);
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [OrderStatus::Preparing, OrderStatus::Ready]);
    }

    public function markReady(): void
    {
        $this->update(['status' => OrderStatus::Ready, 'ready_at' => now()]);
    }

    public function markCollected(): void
    {
        $this->update(['status' => OrderStatus::Collected, 'collected_at' => now()]);
    }

    public function cancel(): void
    {
        $this->update(['status' => OrderStatus::Cancelled]);
    }

    /**
     * One step back, for a button pressed by mistake: collected orders become ready
     * again, and ready orders go back to being prepared.
     */
    public function stepBack(): void
    {
        match ($this->status) {
            OrderStatus::Collected => $this->update(['status' => OrderStatus::Ready, 'collected_at' => null]),
            OrderStatus::Ready => $this->update(['status' => OrderStatus::Preparing, 'ready_at' => null]),
            default => null,
        };
    }
}
