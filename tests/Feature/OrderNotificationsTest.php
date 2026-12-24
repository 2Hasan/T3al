<?php

namespace Tests\Feature;

use App\Actions\RenewCardLink;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\AppSetting;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Support\WebPush;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The promise on the home page: the customer's phone is told when the order is ready.
 */
class OrderNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The notice goes out after the page has answered. Tests send it at once.
        $this->withoutDefer();
        Http::preventStrayRequests();
    }

    /**
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}}
     */
    private function phone(string $endpoint = 'https://fcm.googleapis.com/fcm/send/phone-1'): array
    {
        $phone = PushSubscription::factory()->raw(['loyalty_card_id' => 0]);

        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => $phone['public_key'], 'auth' => $phone['auth_token']]];
    }

    private function order(LoyaltyCard $card, int $number = 55): Order
    {
        return Order::factory()->create(['merchant_id' => $card->merchant_id, 'loyalty_card_id' => $card->id, 'number' => $number]);
    }

    public function test_a_customer_turns_notifications_on_and_off(): void
    {
        $card = LoyaltyCard::factory()->create();
        $phone = $this->phone();

        $this->postJson(route('cards.notifications.store', $card), $phone)->assertNoContent();
        $this->postJson(route('cards.notifications.store', $card), $phone)->assertNoContent();
        $this->assertSame(1, $card->pushSubscriptions()->count(), 'The same phone is kept once.');

        $this->deleteJson(route('cards.notifications.destroy', $card), ['endpoint' => $phone['endpoint']])->assertNoContent();
        $this->assertSame(0, $card->pushSubscriptions()->count());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refusedAddresses(): array
    {
        return [
            'another site' => ['https://internal.example.com/hook'],
            'a name that only ends like a push service' => ['https://evilpush.apple.com/x'],
            'an address of the server itself in front of a push service' => ['https://127.0.0.1\\.push.apple.com/x'],
            'an encoded slash in the name' => ['https://127.0.0.1%2f.push.apple.com/x'],
            'a list instead of an address' => [['https://fcm.googleapis.com/x']],
        ];
    }

    #[DataProvider('refusedAddresses')]
    public function test_an_address_outside_the_browsers_push_services_is_refused(mixed $address): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->postJson(route('cards.notifications.store', $card), ['endpoint' => $address] + $this->phone())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('endpoint');

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_a_card_keeps_a_limited_number_of_phones(): void
    {
        $card = LoyaltyCard::factory()->create();

        foreach (range(1, PushSubscription::MAX_PER_CARD + 2) as $number) {
            $this->travel(1)->minutes();
            $this->postJson(route('cards.notifications.store', $card), $this->phone('https://fcm.googleapis.com/fcm/send/phone-'.$number))->assertNoContent();
        }

        $this->assertSame(PushSubscription::MAX_PER_CARD, $card->pushSubscriptions()->count());
        $this->assertFalse($card->pushSubscriptions()->where('endpoint', 'like', '%phone-1')->exists(), 'The oldest one makes room.');
    }

    public function test_notifications_are_not_offered_when_the_plan_has_no_orders(): void
    {
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $this->shopWith(['loyalty_cards'])->id]);
        $card = LoyaltyCard::factory()->create(['loyalty_program_id' => $program->id]);

        $this->postJson(route('cards.notifications.store', $card), $this->phone())->assertNotFound();
    }

    public function test_the_phone_is_told_once_when_the_order_becomes_ready(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(status: 201)]);
        $card = LoyaltyCard::factory()->create();
        PushSubscription::factory()->create(['loyalty_card_id' => $card->id]);
        $order = $this->order($card);
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ManageOrders::class)
            ->call('markReady', $order->id)
            ->assertNotified(__('app.order_ready_number', ['number' => 55]))
            ->call('markReady', $order->id);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Encoding', 'aes128gcm')
            && str_starts_with($request->header('Authorization')[0], 'vapid t='));
    }

    public function test_the_cashier_gets_a_whatsapp_message_when_no_phone_is_following(): void
    {
        $card = LoyaltyCard::factory()->create();
        $order = $this->order($card);
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ManageOrders::class)->call('markReady', $order->id);

        app(NotificationMailbox::class)->flush();
        $list = new Notifications;
        $list->mount();
        $list->pullNotifications();
        $notice = $list->notifications->sole()->toArray();
        $this->assertSame(__('app.order_phone_not_following'), $notice['body']);
        $this->assertStringContainsString('https://wa.me/'.$card->customer->phone, $notice['actions'][0]['url']);
        Http::assertNothingSent();
    }

    public function test_a_phone_that_no_longer_accepts_notices_is_removed(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(status: 410)]);
        $phone = PushSubscription::factory()->create();

        $this->assertFalse(WebPush::send($phone, ['title' => 'x']));
        $this->assertModelMissing($phone);
    }

    public function test_an_unreachable_push_service_does_not_stop_the_cashier(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::failedConnection()]);
        $card = LoyaltyCard::factory()->create();
        PushSubscription::factory()->create(['loyalty_card_id' => $card->id]);
        $order = $this->order($card);
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ManageOrders::class)->call('markReady', $order->id)->assertOk();

        $this->assertNotNull($order->refresh()->ready_at);
    }

    public function test_a_renewed_card_link_stops_notices_to_phones_with_the_old_one(): void
    {
        $phone = PushSubscription::factory()->create();

        app(RenewCardLink::class)->handle($phone->loyaltyCard);

        $this->assertModelMissing($phone);
    }

    public function test_the_key_pair_is_kept_and_replaced_only_when_it_cannot_be_read(): void
    {
        $key = WebPush::publicKey();
        $this->assertNotNull($key);
        $this->assertSame($key, WebPush::publicKey());

        // What is left in the database after the server's APP_KEY has changed.
        DB::table('app_settings')->where('key', AppSetting::PUSH)->update(['value' => 'unreadable']);

        $this->assertNotNull(WebPush::publicKey());
        $this->assertNotSame($key, WebPush::publicKey());
    }
}
