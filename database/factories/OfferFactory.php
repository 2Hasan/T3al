<?php

namespace Database\Factories;

use App\Enums\OfferType;
use App\Models\Merchant;
use App\Models\Offer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'merchant_id' => Merchant::factory(),
            'name' => 'أختام مضاعفة',
            'type' => OfferType::Multiplier,
            'multiplier' => 2,
            'weekdays' => [],
            'bonus_stamps' => 1,
            'is_active' => true,
        ];
    }

    public function birthday(int $bonus = 2): static
    {
        return $this->state(['name' => 'هدية ميلاد', 'type' => OfferType::Birthday, 'multiplier' => null, 'bonus_stamps' => $bonus]);
    }

    public function winBack(int $days = 30, int $bonus = 2): static
    {
        return $this->state(['name' => 'اشتقنا لك', 'type' => OfferType::WinBack, 'multiplier' => null, 'inactive_days' => $days, 'bonus_stamps' => $bonus]);
    }
}
