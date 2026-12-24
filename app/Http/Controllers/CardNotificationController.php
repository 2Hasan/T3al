<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyCard;
use App\Models\PushSubscription;
use App\Support\WebPush;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Turns "tell me when my order is ready" on or off for the phone that has the card open.
 */
class CardNotificationController extends Controller
{
    public function store(Request $request, LoyaltyCard $card): Response
    {
        abort_unless($card->merchant->isOperational() && $card->merchant->hasFeature('order_queue'), 404);

        $data = $request->validate([
            'endpoint' => ['bail', 'required', 'string', 'max:1000', function (string $attribute, string $value, Closure $fail): void {
                if (! WebPush::isAllowedEndpoint($value)) {
                    $fail(__('app.push_unsupported'));
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:60'],
        ]);

        abort_unless(WebPush::areValidKeys($data['keys']['p256dh'], $data['keys']['auth']), 422);

        $card->pushSubscriptions()->updateOrCreate(
            ['endpoint_hash' => WebPush::endpointHash($data['endpoint'])],
            [
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'locale' => app()->getLocale(),
            ],
        );

        $card->pushSubscriptions()
            ->whereNotIn('id', $card->pushSubscriptions()->latest('updated_at')->latest('id')->limit(PushSubscription::MAX_PER_CARD)->pluck('id'))
            ->delete();

        return response()->noContent();
    }

    public function destroy(Request $request, LoyaltyCard $card): Response
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);

        $card->pushSubscriptions()
            ->where('endpoint_hash', WebPush::endpointHash($data['endpoint']))
            ->delete();

        return response()->noContent();
    }
}
