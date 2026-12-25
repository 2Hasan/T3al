<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\LoyaltyCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Models\Concerns\HasMobilePasses;
use Spatie\LaravelMobilePass\Models\MobilePass;

#[Fillable([
    'merchant_id', 'loyalty_program_id', 'customer_id', 'code', 'stamps',
    'rewards_available', 'lifetime_stamps', 'rewards_redeemed', 'last_visit_at', 'birthday_bonus_at',
])]
class LoyaltyCard extends Model
{
    /** @use HasFactory<LoyaltyCardFactory> */
    use HasFactory, HasMobilePasses;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stamps' => 'integer',
            'rewards_available' => 'integer',
            'lifetime_stamps' => 'integer',
            'rewards_redeemed' => 'integer',
            'last_visit_at' => 'datetime',
            'birthday_bonus_at' => 'datetime',
        ];
    }

    /**
     * Unguessable code encoded in the card's QR: it identifies the card at the till
     * and also serves as the customer's private link to their card page.
     */
    public static function generateCode(): string
    {
        do {
            $code = Str::upper(Str::random(12));
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * The stamps out of the number needed, such as "3/10". Without spaces, so it reads in the same
     * order in Arabic.
     */
    public function progress(): string
    {
        return $this->stamps.'/'.$this->loyaltyProgram->stamps_required;
    }

    /**
     * The customer's wallet card on this platform. Copies made before the card link was
     * renewed are expired and do not count.
     */
    public function walletPass(Platform $platform): ?MobilePass
    {
        return $this->mobilePasses()->where('platform', $platform)->whereNull('expired_at')->first();
    }

    /**
     * Links a freshly created wallet pass to this card. Saved quietly because the
     * package treats any update as a balance change and would push it to the wallet.
     */
    public function attachMobilePass(MobilePass $mobilePass): void
    {
        $mobilePass->model()->associate($this);
        $mobilePass->saveQuietly();
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @return BelongsTo<Merchant, $this>
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * @return BelongsTo<LoyaltyProgram, $this>
     */
    public function loyaltyProgram(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<CardActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CardActivity::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * The order that waits at the counter, the newest one if there are more.
     */
    public function readyOrder(): ?Order
    {
        return $this->orders()->current()->where('status', OrderStatus::Ready)->latest('ready_at')->latest('id')->first();
    }

    /**
     * Wallet cards that show a notice. Google's are kept online, and an iPhone tells us that it
     * holds one.
     *
     * @return MorphMany<MobilePass, $this>
     */
    public function notifiedPasses(): MorphMany
    {
        return $this->mobilePasses()
            ->whereNull('expired_at')
            ->where(fn (Builder $passes) => $passes->where('platform', Platform::Google)->orWhereHas('registrations'));
    }

    /**
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * The balance as it is now, stored with each operation so it can be undone.
     *
     * @return array{stamps: int, rewards_available: int, lifetime_stamps: int, rewards_redeemed: int, last_visit_at: ?string, birthday_bonus_at: ?string}
     */
    public function balanceSnapshot(): array
    {
        return [
            'stamps' => $this->stamps,
            'rewards_available' => $this->rewards_available,
            'lifetime_stamps' => $this->lifetime_stamps,
            'rewards_redeemed' => $this->rewards_redeemed,
            'last_visit_at' => $this->last_visit_at?->toIso8601String(),
            'birthday_bonus_at' => $this->birthday_bonus_at?->toIso8601String(),
        ];
    }

    public function stampsRemaining(): int
    {
        return max(0, $this->loyaltyProgram->stamps_required - $this->stamps);
    }
}
