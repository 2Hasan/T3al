<?php

namespace Tests\Feature;

use App\Enums\MerchantStatus;
use App\Enums\OrderStatus;
use App\Models\LoyaltyCard;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_counter_screen_shows_order_numbers_and_no_names(): void
    {
        $card = LoyaltyCard::factory()->create();
        $shop = $card->merchant;
        Order::factory()->create(['merchant_id' => $shop->id, 'loyalty_card_id' => $card->id, 'number' => 301]);
        Order::factory()->create(['merchant_id' => $shop->id, 'number' => 302, 'status' => OrderStatus::Ready, 'ready_at' => now()]);
        Order::factory()->create(['merchant_id' => $shop->id, 'number' => 303, 'status' => OrderStatus::Collected]);
        Order::factory()->create(['number' => 304]);

        $this->get($shop->displayUrl())
            ->assertOk()
            ->assertSee($shop->name)
            ->assertDontSee($card->customer->name)
            ->assertDontSee($card->customer->phone);

        $lanes = $this->getJson($shop->displayUrl().'/live')->assertOk()->json();
        $this->assertSame([301], array_column($lanes['preparing'], 'number'));
        $this->assertSame([302], array_column($lanes['ready'], 'number'));
    }

    public function test_orders_nobody_closed_yesterday_do_not_take_the_place_of_todays_orders(): void
    {
        $shop = $this->shopWith();
        $yesterday = now()->subHours(20);
        Order::factory()->count(24)->create(['merchant_id' => $shop->id, 'number' => 900, 'created_at' => $yesterday]);
        Order::factory()->create(['merchant_id' => $shop->id, 'number' => 901, 'status' => OrderStatus::Ready, 'created_at' => $yesterday, 'ready_at' => $yesterday]);
        Order::factory()->create(['merchant_id' => $shop->id, 'number' => 17]);
        // Ordered yesterday for today, and ready only now.
        Order::factory()->create(['merchant_id' => $shop->id, 'number' => 18, 'status' => OrderStatus::Ready, 'created_at' => $yesterday, 'ready_at' => now()]);

        $lanes = $this->getJson($shop->displayUrl().'/live')->assertOk()->json();

        $this->assertSame([17], array_column($lanes['preparing'], 'number'));
        $this->assertSame([18], array_column($lanes['ready'], 'number'));
    }

    public function test_a_full_screen_keeps_the_newest_numbers(): void
    {
        $shop = $this->shopWith();
        Order::factory()->count(30)->sequence(fn (Sequence $sequence): array => ['number' => $sequence->index + 1])->create(['merchant_id' => $shop->id]);

        $lanes = $this->getJson($shop->displayUrl().'/live')->assertOk()->json();

        $this->assertSame(range(7, 30), array_column($lanes['preparing'], 'number'));
    }

    public function test_a_renewed_link_closes_the_old_screen(): void
    {
        $shop = $this->shopWith();
        $old = $shop->displayUrl();

        $shop->renewDisplayToken();

        $this->get($old)->assertNotFound();
        $this->get($shop->displayUrl())->assertOk();
    }

    public function test_the_screen_closes_with_the_subscription_or_the_plan(): void
    {
        $suspended = $this->shopWith(attributes: ['status' => MerchantStatus::Suspended]);
        $withoutOrders = $this->shopWith(['loyalty_cards']);

        $this->get($suspended->displayUrl())->assertNotFound();
        $this->get($withoutOrders->displayUrl())->assertNotFound();
        $this->get('/screen/unknown')->assertNotFound();
    }
}
