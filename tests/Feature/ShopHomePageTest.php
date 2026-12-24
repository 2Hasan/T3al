<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Enums\MerchantRole;
use App\Enums\OrderStatus;
use App\Filament\Pages\Dashboard;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What the shop's home page shows on its first days, and for each kind of plan.
 */
class ShopHomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_shop_sees_what_to_do_next_and_its_card_instead_of_zeros(): void
    {
        $shop = $this->shopWith();
        LoyaltyProgram::factory()->create(['merchant_id' => $shop->id, 'reward_label' => 'كرك مجاني']);
        $this->actingAsOwnerOf($shop);

        Livewire::test(Dashboard::class)
            ->assertSee([__('app.first_steps'), __('app.your_card'), 'كرك مجاني'])
            ->assertDontSee([__('app.stamps_today'), __('app.stamps_this_week'), __('app.latest_operations')]);
    }

    public function test_the_figures_appear_with_the_first_stamp_and_the_steps_can_be_put_away(): void
    {
        $shop = $this->shopWith();
        $this->stampFor($shop);
        $this->actingAsOwnerOf($shop);

        Livewire::test(Dashboard::class)
            ->assertSee([__('app.stamps_today'), __('app.latest_operations'), __('app.first_steps')])
            ->call('hideFirstSteps')
            ->assertDontSee(__('app.first_steps'));

        Livewire::test(Dashboard::class)->assertDontSee(__('app.first_steps'));
    }

    public function test_a_cashier_cannot_put_the_first_steps_away(): void
    {
        $shop = $this->shopWith();
        $this->actingAsStaffOf($shop);

        Livewire::test(Dashboard::class)->call('hideFirstSteps')->assertForbidden();

        $this->assertNull($shop->refresh()->first_steps_hidden_at);
    }

    public function test_a_plan_without_loyalty_cards_shows_figures_about_orders_only(): void
    {
        $shop = $this->shopWith(['order_queue']);
        $this->travelTo(now('Asia/Bahrain')->setTime(13, 0));
        Order::factory()->create(['merchant_id' => $shop->id, 'status' => OrderStatus::Ready, 'created_at' => now()->subMinutes(30), 'ready_at' => now()->subMinutes(20)]);
        Order::factory()->create(['merchant_id' => $shop->id, 'status' => OrderStatus::Collected, 'created_at' => now()->subMinutes(50), 'ready_at' => now()->subMinutes(36)]);
        Order::factory()->create(['merchant_id' => $shop->id, 'status' => OrderStatus::Cancelled]);
        $cardWords = [__('app.stamps_today'), __('app.rewards_waiting'), __('app.stamps_this_week'), __('app.my_stamps_today'), __('app.my_latest_operations')];

        $this->actingAsOwnerOf($shop);
        Livewire::test(Dashboard::class)
            ->assertSeeInOrder([__('app.orders_today'), '2', __('app.preparation_time'), trans_choice('app.minutes_count', 12, ['count' => 12])])
            ->assertSee(__('app.orders_this_week'))
            ->assertDontSee($cardWords);

        $this->actingAsStaffOf($shop);
        Livewire::test(Dashboard::class)
            ->assertSeeInOrder([OrderStatus::Preparing->label(), '0', OrderStatus::Ready->label(), '1'])
            ->assertDontSee($cardWords);
    }

    public function test_a_shop_that_only_uses_orders_sees_its_week_of_orders(): void
    {
        $shop = $this->shopWith();
        Order::factory()->create(['merchant_id' => $shop->id]);
        $this->actingAsOwnerOf($shop);

        Livewire::test(Dashboard::class)->assertSee(__('app.orders_this_week'))->assertDontSee(__('app.stamps_this_week'));

        $this->stampFor($shop);
        Livewire::test(Dashboard::class)->assertSee(__('app.stamps_this_week'))->assertDontSee(__('app.orders_this_week'));
    }

    public function test_the_chart_is_left_out_after_two_weeks_without_a_stamp(): void
    {
        $shop = $this->shopWith();
        $this->stampFor($shop);
        $this->actingAsOwnerOf($shop);

        $this->travel(10)->days();
        Livewire::test(Dashboard::class)->assertSee(__('app.stamps_this_week'));

        $this->travel(10)->days();
        Livewire::test(Dashboard::class)
            ->assertSee(__('app.latest_operations'))
            ->assertDontSee(__('app.stamps_this_week'));
    }

    public function test_orders_nobody_closed_are_left_out_of_the_figures(): void
    {
        $shop = $this->shopWith(['order_queue']);
        Order::factory()->create(['merchant_id' => $shop->id, 'created_at' => now()->subDays(2)]);
        Order::factory()->create(['merchant_id' => $shop->id, 'status' => OrderStatus::Ready, 'created_at' => now()->subDays(3), 'ready_at' => now()->subDays(2)]);

        $this->actingAsStaffOf($shop);
        Livewire::test(Dashboard::class)
            ->assertSeeInOrder([OrderStatus::Preparing->label(), '0', OrderStatus::Ready->label(), '0'])
            ->assertDontSee(trans_choice('app.attention_slow_orders', 1, ['count' => 1, 'minutes' => 25]));

        // A day until somebody pressed the button is not the time it takes to prepare an order.
        $this->actingAsOwnerOf($shop);
        Livewire::test(Dashboard::class)->assertSeeInOrder([__('app.preparation_time'), '—']);
    }

    private function stampFor(Merchant $shop): void
    {
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $card = LoyaltyCard::factory()->create(['loyalty_program_id' => $program->id]);

        app(AddStamp::class)->handle($card, $this->memberOf($shop, MerchantRole::Staff));
    }
}
