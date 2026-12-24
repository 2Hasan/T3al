<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\ScanCard;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Order;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReadyOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_place_an_order_for_a_card_by_code(): void
    {
        $card = LoyaltyCard::factory()->create();
        $staff = $this->actingAsStaffOf($card->merchant);

        Livewire::test(ManageOrders::class)
            ->set('orderNumber', '17')
            ->set('orderLookup', $card->code)
            ->set('orderNote', 'Latte, extra hot')
            ->call('submitOrder')
            ->assertHasNoErrors()
            ->assertSet('orderNumber', '')
            ->assertSee($card->customer->name);

        $order = Order::sole();
        $this->assertSame($card->id, $order->loyalty_card_id);
        $this->assertSame(17, $order->number);
        $this->assertSame(OrderStatus::Preparing, $order->status);
        $this->assertSame('Latte, extra hot', $order->note);
        $this->assertSame($staff->id, $order->created_by);
    }

    public function test_an_order_without_a_card_is_accepted(): void
    {
        $this->actingAsStaffOf($this->shopWith());

        Livewire::test(ManageOrders::class)->set('orderNumber', '5')->call('submitOrder')->assertHasNoErrors();

        $this->assertNull(Order::sole()->loyalty_card_id);
    }

    public function test_the_same_order_number_can_be_used_again(): void
    {
        $shop = $this->shopWith();
        Order::factory()->create(['merchant_id' => $shop->id, 'number' => 17]);
        $this->actingAsStaffOf($shop);

        Livewire::test(ManageOrders::class)->set('orderNumber', '17')->call('submitOrder')->assertHasNoErrors();

        $this->assertSame(2, Order::query()->where('number', 17)->count());
    }

    public function test_numbers_typed_on_an_arabic_keyboard_are_understood(): void
    {
        $card = LoyaltyCard::factory()->create();
        $card->customer->update(['phone' => '97336123456']);
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ManageOrders::class)
            ->set('orderNumber', '٤٢')
            ->set('orderLookup', '٣٦١٢ ٣٤٥٦')
            ->call('submitOrder')
            ->assertHasNoErrors();
        Livewire::test(ScanCard::class)
            ->set('search', '٣٦١٢٣٤٥٦')
            ->call('lookup')
            ->set('orderNumber', '۴۳')
            ->call('submitOrder')
            ->assertHasNoErrors();

        $this->assertSame([42, 43], $card->orders()->pluck('number')->all());
    }

    public function test_the_menu_follows_the_number_of_open_orders(): void
    {
        $shop = $this->shopWith();
        $this->actingAsStaffOf($shop);
        $board = Livewire::test(ManageOrders::class);

        $board->set('orderNumber', '1')->call('submitOrder')->assertDispatched('refresh-sidebar');

        $order = Order::sole();
        $board->call('markReady', $order->id)->assertNotDispatched('refresh-sidebar');
        $board->call('markCollected', $order->id)->assertDispatched('refresh-sidebar');

        // Another device takes an order, and the board notices when it asks for news.
        Order::factory()->create(['merchant_id' => $shop->id]);
        $board->call('refreshLanes')->assertDispatched('refresh-sidebar');
        $board->call('refreshLanes')->assertNotDispatched('refresh-sidebar');
    }

    public function test_an_order_taken_a_moment_ago_says_now(): void
    {
        $shop = $this->shopWith();
        $order = Order::factory()->create(['merchant_id' => $shop->id]);
        $this->actingAsStaffOf($shop);

        Livewire::test(ManageOrders::class)->assertSee(__('app.now'));

        $order->forceFill(['created_at' => now()->subMinutes(5)])->save();
        Livewire::test(ManageOrders::class)->assertDontSee(__('app.now'))->assertSee('منذ 5 دقائق');
    }

    public function test_a_mistake_in_the_form_is_explained_and_nothing_typed_is_lost(): void
    {
        $this->actingAsStaffOf($this->shopWith());

        Livewire::test(ManageOrders::class)
            ->set('orderNumber', '3')
            ->set('orderLookup', 'NOPE1234NOPE')
            ->set('orderNote', 'No sugar')
            ->call('submitOrder')
            ->assertHasErrors('orderLookup')
            ->assertSee(__('app.card_not_found'))
            ->assertSet('orderNumber', '3')
            ->assertSet('orderLookup', 'NOPE1234NOPE')
            ->assertSet('orderNote', 'No sugar')
            ->set('orderNumber', '')
            ->call('submitOrder')
            ->assertHasErrors(['orderNumber' => 'required']);

        $this->assertSame(0, Order::count());
    }

    public function test_a_card_of_another_shop_is_not_found(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->actingAsStaffOf($this->shopWith());

        Livewire::test(ManageOrders::class)
            ->set('orderNumber', '3')
            ->set('orderLookup', $card->code)
            ->call('submitOrder')
            ->assertHasErrors('orderLookup');
    }

    public function test_an_order_moves_through_the_lanes_and_back(): void
    {
        $shop = $this->shopWith();
        $order = Order::factory()->create(['merchant_id' => $shop->id]);
        $this->actingAsStaffOf($shop);

        $page = Livewire::test(ManageOrders::class);
        $this->assertCount(1, $page->get('lanes')['preparing']);

        $page->call('markReady', $order->id);
        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);
        $this->assertNotNull($order->ready_at);

        $page->call('markCollected', $order->id);
        $this->assertSame(OrderStatus::Collected, $order->refresh()->status);

        $page->call('stepBack', $order->id);
        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);

        $page->call('stepBack', $order->id);
        $this->assertSame(OrderStatus::Preparing, $order->refresh()->status);
        $this->assertNull($order->ready_at);
    }

    public function test_a_cancelled_order_leaves_the_board(): void
    {
        $shop = $this->shopWith();
        $order = Order::factory()->create(['merchant_id' => $shop->id]);
        $this->actingAsStaffOf($shop);

        $page = Livewire::test(ManageOrders::class)
            ->callAction(TestAction::make('cancelOrder')->arguments(['order' => $order->id]))
            ->assertHasNoActionErrors();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertCount(0, $page->get('lanes')['preparing']);
    }

    public function test_the_question_before_cancelling_an_order_offers_to_keep_it(): void
    {
        $shop = $this->shopWith();
        $order = Order::factory()->create(['merchant_id' => $shop->id]);
        $this->actingAsStaffOf($shop);

        Livewire::test(ManageOrders::class)
            ->mountAction(TestAction::make('cancelOrder')->arguments(['order' => $order->id]))
            ->assertMountedActionModalSee('إبقاء الطلب');
    }

    public function test_orders_left_open_for_hours_leave_the_lanes_and_can_be_closed_at_once(): void
    {
        $shop = $this->shopWith();
        $this->travelTo(now('Asia/Bahrain')->setTime(9, 0));
        $yesterday = now()->subHours(14);
        $preparing = Order::factory()->create(['merchant_id' => $shop->id, 'number' => 71, 'created_at' => $yesterday]);
        $ready = Order::factory()->create(['merchant_id' => $shop->id, 'number' => 72, 'status' => OrderStatus::Ready, 'created_at' => $yesterday, 'ready_at' => $yesterday]);
        $today = Order::factory()->create(['merchant_id' => $shop->id, 'number' => 73]);
        $elsewhere = Order::factory()->create(['created_at' => $yesterday]);
        $notice = trans_choice('app.old_orders', 2, ['count' => 2, 'hours' => 12]);
        $this->actingAsStaffOf($shop);

        $board = Livewire::test(ManageOrders::class)->assertSee($notice);
        $this->assertSame([73], $board->get('lanes')['preparing']->pluck('number')->all());

        $board->toggle('showOldOrders');
        $this->assertSame([71, 73], $board->get('lanes')['preparing']->pluck('number')->all());
        $this->assertSame([72], $board->get('lanes')['ready']->pluck('number')->all());

        $board->callAction('closeOldOrders')->assertHasNoActionErrors()->assertDontSee($notice);
        $this->assertSame([OrderStatus::Collected, OrderStatus::Collected], [$preparing->refresh()->status, $ready->refresh()->status]);
        $this->assertSame([OrderStatus::Preparing, OrderStatus::Preparing], [$today->refresh()->status, $elsewhere->refresh()->status]);
        $this->assertCount(0, $board->get('lanes')['collected'], 'Old orders do not count as collected today.');
    }

    public function test_a_long_lane_says_how_many_orders_it_really_holds(): void
    {
        $shop = $this->shopWith();
        Order::factory()->count(22)->create(['merchant_id' => $shop->id, 'status' => OrderStatus::Collected, 'collected_at' => now()]);
        $this->actingAsStaffOf($shop);

        $board = Livewire::test(ManageOrders::class)->assertSee(__('app.lane_newest', ['shown' => 20, 'total' => 22]));

        $this->assertCount(20, $board->get('lanes')['collected']);
        $this->assertSame(22, $board->get('laneCounts')['collected']);
    }

    public function test_staff_cannot_touch_the_orders_of_another_shop(): void
    {
        $order = Order::factory()->create();
        $this->actingAsStaffOf($this->shopWith());

        Livewire::test(ManageOrders::class)->call('markReady', $order->id)->assertNotFound();

        $this->assertSame(OrderStatus::Preparing, $order->refresh()->status);
    }

    public function test_the_till_starts_an_order_for_the_open_card(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ScanCard::class)
            ->call('lookupScanned', $card->code)
            ->set('orderNumber', '88')
            ->call('submitOrder')
            ->assertHasNoErrors()
            ->assertNotified(__('app.order_created_number', ['number' => 88]));

        $this->assertSame($card->id, Order::sole()->loyalty_card_id);
    }

    public function test_the_till_takes_no_orders_when_the_plan_does_not_include_them(): void
    {
        $shop = $this->shopWith(['loyalty_cards']);
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $card = LoyaltyCard::factory()->create(['loyalty_program_id' => $program->id]);
        $this->actingAsStaffOf($shop);

        Livewire::test(ScanCard::class)
            ->call('lookupScanned', $card->code)
            ->assertDontSee(__('app.order_number'))
            ->set('orderNumber', '88')
            ->call('submitOrder')
            ->assertForbidden();

        $this->assertSame(0, Order::count());
    }
}
