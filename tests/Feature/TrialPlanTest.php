<?php

namespace Tests\Feature;

use App\Enums\MerchantStatus;
use App\Filament\Pages\Subscription;
use App\Filament\Pages\Tenancy\RegisterMerchant;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Which plan a shop tries for free: the one chosen on the home page, then any other offered
 * plan until the shop starts paying.
 */
class TrialPlanTest extends TestCase
{
    use RefreshDatabase;

    private Plan $basic;

    private Plan $complete;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basic = Plan::factory()->create(['name' => 'الأساسية', 'sort_order' => 1]);
        $this->complete = Plan::factory()->create(['name' => 'المتكاملة', 'sort_order' => 2, 'features' => ['loyalty_cards', 'order_queue']]);
    }

    public function test_the_plan_chosen_from_the_price_list_is_the_one_the_new_shop_tries(): void
    {
        $signUpUrl = route('filament.merchant.auth.register', ['plan' => $this->complete->slug]);
        $this->get('/')->assertOk()->assertSee($signUpUrl, false);
        $this->get($signUpUrl)->assertOk();

        $this->registerShop()->assertHasNoFormErrors();

        $this->assertSame($this->complete->id, Merchant::sole()->plan_id);
    }

    public function test_someone_who_did_not_choose_starts_with_the_first_plan_and_may_pick_another(): void
    {
        $this->registerShop()->assertHasNoFormErrors();
        $this->registerShop(['plan_id' => $this->complete->id])->assertHasNoFormErrors();

        $this->assertSame([$this->basic->id, $this->complete->id], Merchant::query()->orderBy('id')->pluck('plan_id')->all());
    }

    public function test_a_plan_that_is_not_offered_cannot_be_tried(): void
    {
        $this->complete->update(['is_active' => false]);
        // A second offered plan, because the form asks only when there is a choice.
        Plan::factory()->create(['sort_order' => 3]);
        $this->get(route('filament.merchant.auth.register', ['plan' => $this->complete->slug]))->assertOk();
        $this->get('/app/register?plan[]=x')->assertOk();

        $this->registerShop(['plan_id' => $this->complete->id])->assertHasFormErrors(['plan_id']);
        $this->registerShop()->assertHasNoFormErrors();

        $this->assertSame($this->basic->id, Merchant::sole()->plan_id);
        $this->actingAsOwnerOf(Merchant::sole());
        Livewire::test(Subscription::class)->call('mountAction', 'tryPlan', ['plan' => $this->complete->id])->assertNotFound();
        $this->assertSame($this->basic->id, Merchant::sole()->plan_id);
    }

    public function test_a_shop_on_trial_moves_to_another_plan_and_keeps_its_end_date(): void
    {
        $shop = Merchant::factory()->create(['plan_id' => $this->basic->id, 'trial_ends_at' => now()->addDays(9)]);
        $this->actingAsOwnerOf($shop);
        $trialEnd = $shop->trial_ends_at->toDateTimeString();

        Livewire::test(Subscription::class)
            ->callAction('tryPlan', arguments: ['plan' => $this->complete->id])
            ->assertNotified(__('app.plan_changed', ['plan' => 'المتكاملة']));

        $shop->refresh();
        $this->assertSame($this->complete->id, $shop->plan_id);
        $this->assertSame($trialEnd, $shop->trial_ends_at->toDateTimeString());
        $this->get("/app/{$shop->slug}/orders")->assertOk();
    }

    public function test_a_shop_that_pays_asks_the_administration_to_change_its_plan(): void
    {
        $shop = Merchant::factory()->create(['plan_id' => $this->basic->id, 'status' => MerchantStatus::Active, 'paid_until' => now()->addMonth()]);
        $this->actingAsOwnerOf($shop);

        Livewire::test(Subscription::class)
            ->assertDontSee(__('app.try_plan'))
            ->call('mountAction', 'tryPlan', ['plan' => $this->complete->id])
            ->assertForbidden();

        $this->assertSame($this->basic->id, $shop->refresh()->plan_id);
    }

    /**
     * @param  array<string, mixed>  $choices
     */
    private function registerShop(array $choices = []): Testable
    {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('merchant');

        return Livewire::test(RegisterMerchant::class)
            ->fillForm(['name' => 'محمصة الحد', 'reward_label' => 'قهوة مجانية', ...$choices])
            ->call('register');
    }
}
