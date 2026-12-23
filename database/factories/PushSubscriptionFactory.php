<?php

namespace Database\Factories;

use App\Models\LoyaltyCard;
use App\Models\PushSubscription;
use App\Support\WebPush;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PushSubscription>
 */
class PushSubscriptionFactory extends Factory
{
    /**
     * A phone with a real key, so messages can be encrypted for it in tests.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = openssl_pkey_get_details(openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]));
        $point = "\x04".str_pad($key['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($key['ec']['y'], 32, "\0", STR_PAD_LEFT);

        return [
            'loyalty_card_id' => LoyaltyCard::factory(),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.fake()->unique()->sha1(),
            'endpoint_hash' => fn (array $attributes): string => WebPush::endpointHash($attributes['endpoint']),
            'public_key' => WebPush::encode($point),
            'auth_token' => WebPush::encode(random_bytes(16)),
            'locale' => 'ar',
        ];
    }
}
