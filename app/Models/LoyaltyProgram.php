<?php

namespace App\Models;

use App\Actions\RefreshWalletCards;
use App\Support\StampIcon;
use Database\Factories\LoyaltyProgramFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

#[Fillable([
    'merchant_id', 'name', 'stamps_required', 'reward_label',
    'background_color', 'foreground_color', 'label_color', 'stamp_icon', 'terms', 'is_active',
    'google_class_synced_at',
])]
class LoyaltyProgram extends Model
{
    /** @use HasFactory<LoyaltyProgramFactory> */
    use HasFactory;

    /** What wallet cards show. A change to anything else does not concern them. */
    private const IN_WALLETS = [
        'name', 'stamps_required', 'reward_label', 'terms',
        'background_color', 'foreground_color', 'label_color', 'stamp_icon',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'background_color' => '#134533',
        'foreground_color' => '#BEE9D1',
        'label_color' => '#D3E8DC',
        'stamp_icon' => 'smile',
    ];

    protected static function booted(): void
    {
        static::updated(function (LoyaltyProgram $program): void {
            if ($program->wasChanged(self::IN_WALLETS)) {
                $program->refreshWalletCards();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stamps_required' => 'integer',
            'is_active' => 'boolean',
            'google_class_synced_at' => 'datetime',
        ];
    }

    /**
     * Makes this the card new customers get. A shop hands out one card at a time, and
     * customers who have another card keep collecting on it.
     */
    public function makeCurrent(): void
    {
        DB::transaction(function (): void {
            static::query()
                ->where('merchant_id', $this->merchant_id)
                ->whereKeyNot($this->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $this->update(['is_active' => true]);
        });
    }

    /**
     * Shows the program as it is now on the cards that customers keep in their phones. It starts
     * after the page has answered.
     */
    public function refreshWalletCards(): void
    {
        defer(fn () => app(RefreshWalletCards::class)->handle($this));
    }

    /**
     * The colours and the stamp icon, for the pictures of wallet cards.
     *
     * @return array{background: string, foreground: string, label: string, icon: string}
     */
    public function look(): array
    {
        return [
            'background' => $this->background_color,
            'foreground' => $this->foreground_color,
            'label' => $this->label_color,
            'icon' => StampIcon::valid($this->stamp_icon),
        ];
    }

    /**
     * The Google Wallet class suffix for this program. The environment prefix keeps
     * local and production data apart when they share one Google issuer account.
     */
    public function googleClassSuffix(): string
    {
        return app()->environment().'-program-'.($this->id ?? 'trial');
    }

    /**
     * @return BelongsTo<Merchant, $this>
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * @return HasMany<LoyaltyCard, $this>
     */
    public function loyaltyCards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }
}
