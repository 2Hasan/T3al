<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Enums\MerchantRole;
use App\Enums\MerchantStatus;
use App\Enums\OrderStatus;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Offer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CardPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile-pass.apple.certificate_path' => '/path/to/certificate.p12']);
    }

    public function test_the_card_page_offers_nothing_that_changes_the_balance(): void
    {
        $card = LoyaltyCard::factory()->withStamps(3)->create();

        $this->get(route('cards.show', $card))
            ->assertOk()
            ->assertSee($card->customer->name)
            ->assertSee(route('cards.apple', $card))
            ->assertDontSee('<form', false);
    }

    public function test_an_unknown_card_code_is_not_found(): void
    {
        $this->get('/c/NOTAREALCODE')->assertNotFound();
    }

    public function test_customers_cannot_sign_themselves_up(): void
    {
        $merchant = Merchant::factory()->create();

        $this->get("/j/{$merchant->slug}")->assertNotFound();
        $this->post("/j/{$merchant->slug}", ['name' => 'X', 'phone' => '36123456'])->assertNotFound();
        $this->assertSame(0, LoyaltyCard::count());
    }

    public function test_the_wallet_is_not_mentioned_until_a_certificate_is_configured(): void
    {
        config(['mobile-pass.apple.certificate_path' => null]);
        $card = LoyaltyCard::factory()->create();

        $this->get(route('cards.show', $card))
            ->assertOk()
            ->assertDontSee(route('cards.apple', $card))
            ->assertDontSee('Wallet');
        $this->get(route('cards.apple', $card))->assertNotFound();
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function devices(): array
    {
        return [
            'an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', true, false],
            'an Android phone' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Mobile Safari/537.36', false, true],
            'a computer' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Safari/605.1.15', true, true],
        ];
    }

    #[DataProvider('devices')]
    public function test_each_phone_is_offered_the_wallet_it_has(string $device, bool $seesApple, bool $seesGoogle): void
    {
        config(['mobile-pass.google.issuer_id' => '3388000000000000001', 'mobile-pass.google.service_account_key' => '{}']);
        $card = LoyaltyCard::factory()->create();

        $page = $this->withHeader('User-Agent', $device)->get(route('cards.show', $card))->assertOk()->getContent();

        $this->assertSame($seesApple, str_contains($page, route('cards.apple', $card)));
        $this->assertSame($seesGoogle, str_contains($page, route('cards.google', $card)));
    }

    public function test_an_android_phone_sees_nothing_about_wallets_when_only_apple_is_set_up(): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->withHeader('User-Agent', self::devices()['an Android phone'][0])
            ->get(route('cards.show', $card))
            ->assertOk()
            ->assertDontSee('Wallet')
            ->assertDontSee(__('app.wallet_keep'));
    }

    public function test_an_open_page_receives_new_stamps_without_a_refresh(): void
    {
        $card = LoyaltyCard::factory()->create();
        $before = $this->getJson(route('cards.live', $card))->assertOk()->json();

        app(AddStamp::class)->handle($card, $this->memberOf($card->merchant, MerchantRole::Staff), 2);
        $after = $this->getJson(route('cards.live', $card))->assertOk()->json();

        $this->assertSame(0, $before['stamps']);
        $this->assertSame(2, $after['stamps']);
        $this->assertNotSame($before['version'], $after['version']);
    }

    public function test_the_page_shows_the_customers_open_orders_with_the_ready_one_first(): void
    {
        $card = LoyaltyCard::factory()->create();
        $order = ['merchant_id' => $card->merchant_id, 'loyalty_card_id' => $card->id];
        Order::factory()->create([...$order, 'number' => 41]);
        $ready = Order::factory()->create([...$order, 'number' => 42, 'status' => OrderStatus::Ready, 'ready_at' => now()]);
        Order::factory()->create([...$order, 'number' => 43, 'status' => OrderStatus::Collected, 'collected_at' => now()]);
        Order::factory()->create(['merchant_id' => $card->merchant_id, 'number' => 44]);

        $this->get(route('cards.show', $card))
            ->assertOk()
            ->assertSeeInOrder([__('app.your_order_ready'), 42, __('app.your_order_preparing'), 41])
            ->assertDontSee('>43<', false)
            ->assertDontSee('>44<', false);

        $this->getJson(route('cards.live', $card))->assertJson(['ready' => [$ready->id], 'open' => true]);
    }

    public function test_an_order_from_yesterday_comes_back_when_it_is_ready(): void
    {
        $card = LoyaltyCard::factory()->create();
        $order = Order::factory()->create(['merchant_id' => $card->merchant_id, 'loyalty_card_id' => $card->id, 'created_at' => now()->subHours(20)]);

        $this->getJson(route('cards.live', $card))->assertOk()->assertJson(['open' => false]);

        $order->markReady();
        $this->getJson(route('cards.live', $card))->assertOk()->assertJson(['open' => true, 'ready' => [$order->id]]);
    }

    public function test_the_page_hides_orders_when_the_plan_does_not_include_them(): void
    {
        $shop = $this->shopWith(['loyalty_cards']);
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $card = LoyaltyCard::factory()->create(['loyalty_program_id' => $program->id]);
        Order::factory()->create(['merchant_id' => $shop->id, 'loyalty_card_id' => $card->id]);

        $this->getJson(route('cards.live', $card))->assertJson(['open' => false]);
        $this->get(route('cards.show', $card))->assertOk()->assertDontSee(__('app.your_order_preparing'));
    }

    public function test_the_page_names_an_offer_the_customer_gets_today(): void
    {
        $card = LoyaltyCard::factory()->create();
        Offer::factory()->create(['merchant_id' => $card->merchant_id, 'name' => 'أختام مضاعفة اليوم']);

        $this->get(route('cards.show', $card))->assertOk()->assertSee('أختام مضاعفة اليوم');
    }

    public function test_a_customer_keeps_the_card_page_when_the_shop_is_suspended(): void
    {
        $card = LoyaltyCard::factory()->withStamps(4)->create();
        $card->merchant->update(['status' => MerchantStatus::Suspended]);

        $this->get(route('cards.show', $card))->assertOk()->assertSee($card->customer->name);
    }

    public function test_the_page_can_be_added_to_the_home_screen(): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->get(route('cards.manifest', $card))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJson(['name' => $card->merchant->name, 'start_url' => "/c/{$card->code}", 'display' => 'standalone']);
    }
}
