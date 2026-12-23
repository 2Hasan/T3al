<?php

namespace App\Models;

use App\Enums\CardActivityType;
use Database\Factories\CardActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One operation at the till: stamps added or a reward redeemed. A mistake is undone by
 * marking the row as reversed, so the log always shows what happened. Counting uses the
 * "counted" scope, which leaves reversed rows out.
 */
#[Fillable(['merchant_id', 'loyalty_card_id', 'user_id', 'type', 'quantity', 'bonus', 'card_before', 'reversed_at', 'reversed_by'])]
class CardActivity extends Model
{
    /** @use HasFactory<CardActivityFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CardActivityType::class,
            'quantity' => 'integer',
            'bonus' => 'integer',
            'card_before' => 'array',
            'reversed_at' => 'datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * Operations that still stand. Every total and report uses this scope.
     *
     * @param  Builder<CardActivity>  $query
     * @return Builder<CardActivity>
     */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereNull('reversed_at');
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    /**
     * What happened, in one short phrase: "2 stamps" or "Reward redeemed".
     */
    public function summary(): string
    {
        return $this->type === CardActivityType::Stamp
            ? trans_choice('app.stamps_count', $this->quantity, ['count' => $this->quantity])
            : __('app.reward_redeemed');
    }
}
