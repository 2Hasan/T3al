<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Actions\RenewCardLink;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\AppSetting;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\WebPush;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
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

    /**
     * A customer who added the card to Google Wallet and never turned on anything else.
     */
    private function cardInGoogleWallet(PromiseInterface $answerToNotices): LoyaltyCard
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $privateKey);
        config([
            'app.url' => 'https://cards.example.com',
            'mobile-pass.google.issuer_id' => '3388000000000000001',
            'mobile-pass.google.service_account_key' => json_encode(['type' => 'service_account', 'client_email' => 'cards@example.com', 'private_key' => $privateKey]),
        ]);
        cache()->put('mobile-pass.google.access-token', 'test-token', 3600);
        Http::fake(['*/addMessage' => $answerToNotices, 'walletobjects.googleapis.com/*' => Http::response(['id' => 'ok'])]);

        $card = LoyaltyCard::factory()->create();
        $this->get(route('cards.google', $card));

        return $card;
    }

    /**
     * What the cashier is told after pressing "ready".
     *
     * @return array<string, mixed>
     */
    private function pressReady(Order $order): array
    {
        $this->actingAsStaffOf($order->merchant);
        Livewire::test(ManageOrders::class)->call('markReady', $order->id);

        app(NotificationMailbox::class)->flush();
        $list = new Notifications;
        $list->mount();
        $list->pullNotifications();

        return $list->notifications->sole()->toArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function googleNotices(): array
    {
        return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/addMessage'))
            ->map(fn (array $pair): array => $pair[0]['message'])->values()->all();
    }

    public function test_a_card_in_google_wallet_gets_the_notice_without_turning_anything_on(): void
    {
        $card = $this->cardInGoogleWallet(Http::response(['resource' => ['hasUsers' => true]]));

        $answer = $this->pressReady($this->order($card));

        $this->assertSame(__('app.order_wallet_notified'), $answer['body']);
        $this->assertStringContainsString('https://wa.me/', $answer['actions'][0]['url'], 'Google may show the notice late.');
        $notice = $this->googleNotices()[0];
        $this->assertSame('TEXT_AND_NOTIFY', $notice['messageType']);
        $this->assertSame('طلبك رقم 55 جاهز', $notice['header']);
        $this->assertSame("تفضّل باستلامه من {$card->merchant->name}.", $notice['body']);
        $this->assertSame('Order 55 is ready', $notice['localizedHeader']['translatedValues'][0]['value']);
    }

    /**
     * @return array<string, array{int, array<string, mixed>, int}>
     */
    public static function noticesThatDoNotArrive(): array
    {
        return [
            'the card was never saved on a phone' => [200, ['resource' => ['hasUsers' => false]], 0],
            'the customer had all notices of the day' => [429, ['error' => ['message' => 'QuotaExceededException']], 0],
            'Google is down' => [503, ['error' => 'down'], 1],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('noticesThatDoNotArrive')]
    public function test_the_cashier_gets_a_whatsapp_message_when_the_wallet_did_not_take_the_notice(int $status, array $body, int $reports): void
    {
        Exceptions::fake();
        $card = $this->cardInGoogleWallet(Http::response($body, $status));

        $answer = $this->pressReady($this->order($card));

        $this->assertSame(__('app.order_phone_not_following'), $answer['body']);
        $this->assertStringContainsString('https://wa.me/', $answer['actions'][0]['url']);
        Exceptions::assertReportedCount($reports);
    }

    public function test_a_phone_that_allowed_notices_is_told_once_and_not_by_the_wallet_too(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(status: 201)]);
        $card = $this->cardInGoogleWallet(Http::response(['resource' => ['hasUsers' => true]]));
        PushSubscription::factory()->create(['loyalty_card_id' => $card->id]);

        $answer = $this->pressReady($this->order($card));

        $this->assertSame(__('app.order_phone_notified'), $answer['body']);
        $this->assertSame([], $answer['actions']);
        $this->assertSame([], $this->googleNotices());
    }

    public function test_the_wallet_takes_over_when_the_browser_no_longer_accepts_notices(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(status: 410)]);
        $card = $this->cardInGoogleWallet(Http::response(['resource' => ['hasUsers' => true]]));
        PushSubscription::factory()->create(['loyalty_card_id' => $card->id]);

        $this->pressReady($this->order($card));

        $this->assertCount(1, $this->googleNotices());
    }

    public function test_stamps_leave_a_notice_of_the_day_for_an_order(): void
    {
        $card = $this->cardInGoogleWallet(Http::response(['resource' => ['hasUsers' => true]]));

        foreach (range(1, 4) as $ignored) {
            app(AddStamp::class)->handle($card, User::factory()->create());
        }

        $this->assertCount(2, $this->googleNotices());
    }

    public function test_a_collected_order_leaves_the_wallet_card(): void
    {
        $card = $this->cardInGoogleWallet(Http::response(['resource' => ['hasUsers' => true]]));
        $order = $this->order($card);
        $this->pressReady($order);

        $order->refresh()->markCollected();

        [$last] = Http::recorded()->last();
        $this->assertSame('PATCH', $last->method());
        $this->assertSame(['messages' => []], $last->data());
    }

    public function test_the_orders_board_marks_customers_whose_wallet_card_gets_the_notice(): void
    {
        $card = $this->cardInGoogleWallet(Http::response(['resource' => ['hasUsers' => true]]));
        $this->order($card);
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ManageOrders::class)->assertSee(__('app.phone_gets_notice'));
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
