<?php

namespace App\Models;

use Database\Factories\PushSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone that asked to be told when an order is ready. The browser gives us an address
 * at its push service (Google, Apple, Mozilla or Microsoft) and the keys to encrypt for it.
 */
#[Fillable(['loyalty_card_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'locale'])]
#[Hidden(['endpoint', 'public_key', 'auth_token'])]
class PushSubscription extends Model
{
    /** @use HasFactory<PushSubscriptionFactory> */
    use HasFactory;

    /** Phones per card. The oldest is dropped when a new one is added. */
    public const MAX_PER_CARD = 5;

    /**
     * @return BelongsTo<LoyaltyCard, $this>
     */
    public function loyaltyCard(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class);
    }
}
