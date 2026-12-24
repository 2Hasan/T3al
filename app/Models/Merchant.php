<?php

namespace App\Models;

use App\Enums\MerchantRole;
use App\Enums\MerchantStatus;
use Carbon\Carbon;
use Database\Factories\MerchantFactory;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'logo_path', 'display_token', 'timezone', 'trial_ends_at', 'plan_id', 'status', 'paid_until', 'first_steps_hidden_at'])]
class Merchant extends Model implements HasAvatar
{
    /** @use HasFactory<MerchantFactory> */
    use HasFactory;

    /** From this many days before the end, a shop is listed as needing a call. */
    public const ENDING_SOON_DAYS = 14;

    /** Where logos are kept on the private disk. Nothing outside it is ever served as a logo. */
    public const LOGO_FOLDER = 'logos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'trial',
    ];

    protected static function booted(): void
    {
        static::updated(function (Merchant $merchant): void {
            if ($merchant->wasChanged(['name', 'logo_path'])) {
                $merchant->loyaltyPrograms()->get()->each->refreshWalletCards();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'paid_until' => 'datetime',
            'first_steps_hidden_at' => 'datetime',
            'status' => MerchantStatus::class,
        ];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function owners(): BelongsToMany
    {
        return $this->users()->wherePivot('role', MerchantRole::Owner->value);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<LoyaltyProgram, $this>
     */
    public function loyaltyPrograms(): HasMany
    {
        return $this->hasMany(LoyaltyProgram::class);
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<LoyaltyCard, $this>
     */
    public function loyaltyCards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }

    /**
     * @return HasMany<CardActivity, $this>
     */
    public function cardActivities(): HasMany
    {
        return $this->hasMany(CardActivity::class);
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Offer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /**
     * The card new customers get.
     */
    public function activeProgram(): ?LoyaltyProgram
    {
        return $this->loyaltyPrograms()->where('is_active', true)->latest('id')->first();
    }

    public function roleOf(User $user): ?MerchantRole
    {
        $role = $this->users()->whereKey($user->getKey())->first()?->pivot->role;

        return $role === null ? null : MerchantRole::from($role);
    }

    /**
     * Whether the shop can use its tools. A suspended shop, or one whose period has ended,
     * keeps its data but cannot stamp. The dates are checked here too, so a shop stops on
     * time even if the nightly job did not run.
     */
    public function isOperational(): bool
    {
        return $this->status->isOperational() && ! $this->periodHasEnded();
    }

    /**
     * True from the day after the last day of the period, in the shop's own time.
     */
    public function periodHasEnded(): bool
    {
        $end = $this->periodEndsAt();

        return $end !== null && $end->copy()->setTimezone($this->timezone)->endOfDay()->isPast();
    }

    /**
     * The monthly bill: every branch at the plan's price per branch.
     */
    public function monthlyAmount(?int $branches = null): string
    {
        // Work in fils (thousandths of a dinar) so money never goes through floating point.
        $filsPerBranch = (int) round(((float) ($this->plan?->price_per_branch ?? 0)) * 1000);
        $count = $branches ?? $this->branches()->count();
        $fils = $filsPerBranch * max(1, $count);

        return number_format($fils / 1000, 3, '.', '');
    }

    /**
     * The date the current period ends: the trial end while on trial, otherwise the paid
     * end. An active shop without a paid date has no end.
     */
    public function periodEndsAt(): ?Carbon
    {
        return match ($this->status) {
            MerchantStatus::Trial => $this->trial_ends_at,
            MerchantStatus::Active => $this->paid_until,
            MerchantStatus::Suspended => $this->paid_until ?? $this->trial_ends_at,
        };
    }

    /**
     * The last day of the period as people read it, such as "23 December 2026".
     */
    public function periodEndLabel(string $format = 'D MMMM YYYY'): ?string
    {
        return $this->periodEndsAt()?->copy()->setTimezone($this->timezone)->locale(app()->getLocale())->isoFormat($format);
    }

    /**
     * Whole days until the last day of the period: 0 means it ends today.
     */
    public function daysLeft(): ?int
    {
        $end = $this->periodEndsAt();

        return $end === null
            ? null
            : (int) now($this->timezone)->startOfDay()->diffInDays($end->copy()->setTimezone($this->timezone)->startOfDay(), false);
    }

    /**
     * Shops whose current period ends within the given number of days. Each shop is
     * compared by the date that applies to it, so an old trial date never flags a shop
     * that has already paid.
     *
     * @param  Builder<Merchant>  $query
     * @return Builder<Merchant>
     */
    public function scopeEndingWithin(Builder $query, int $days): Builder
    {
        $period = [
            now(config('t3al.timezone'))->startOfDay()->utc(),
            now(config('t3al.timezone'))->addDays($days)->endOfDay()->utc(),
        ];

        return $query->where(function (Builder $query) use ($period) {
            $query
                ->where(fn (Builder $trial) => $trial->where('status', MerchantStatus::Trial)->whereBetween('trial_ends_at', $period))
                ->orWhere(fn (Builder $paid) => $paid->where('status', MerchantStatus::Active)->whereBetween('paid_until', $period));
        });
    }

    /**
     * The address of the shop's order screen. The token is what keeps the page private,
     * so it is created on first use and can be replaced.
     */
    public function displayUrl(): string
    {
        if ($this->display_token === null) {
            $this->renewDisplayToken();
        }

        return route('display.show', $this->display_token);
    }

    public function renewDisplayToken(): void
    {
        $this->update(['display_token' => Str::lower(Str::random(32))]);
    }

    /**
     * The shop's logo, served by the app itself so it works without a storage link.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null
            ? null
            : route('shops.logo', ['merchant' => $this, 'v' => substr(md5($this->logo_path), 0, 8)]);
    }

    /**
     * The contents of the logo file, for the pictures of wallet cards.
     */
    public function logoFile(): ?string
    {
        return $this->logo_path === null
            ? null
            : Storage::disk('local')->get(self::LOGO_FOLDER.'/'.basename($this->logo_path));
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->logoUrl();
    }

    public function hasFeature(string $feature): bool
    {
        return $this->plan?->includes($feature) ?? false;
    }
}
