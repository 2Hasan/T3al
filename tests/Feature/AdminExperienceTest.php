<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Enums\MerchantStatus;
use App\Filament\Admin\Resources\Merchants\MerchantResource;
use App\Filament\Admin\Resources\Merchants\Pages\ListMerchants;
use App\Filament\Admin\Resources\Merchants\Pages\ViewMerchant;
use App\Filament\Admin\Resources\Merchants\RelationManagers\PaymentsRelationManager;
use App\Filament\Admin\Resources\Payments\Pages\ManagePayments;
use App\Filament\Admin\Resources\Plans\Pages\ManagePlans;
use App\Filament\Pages\Auth\ResetPassword;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Plan;
use App\Support\Money;
use App\Support\PlatformOverview;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminExperienceTest extends TestCase
{
    use RefreshDatabase;

    private function shopOnPlan(MerchantStatus $status, int $branches): Merchant
    {
        $plan = Plan::factory()->create(['price_per_branch' => '3.000']);
        $shop = Merchant::factory()->create([
            'plan_id' => $plan->id,
            'status' => $status,
            'paid_until' => now()->addMonth(),
        ]);
        $shop->branches()->createMany(array_map(fn (int $i) => ['name' => "Branch {$i}"], range(1, $branches)));

        return $shop;
    }

    public function test_the_plans_page_names_what_each_plan_includes(): void
    {
        $this->actingAsAdmin();
        $plan = Plan::factory()->create(['price_per_branch' => '3.500', 'features' => ['loyalty_cards', 'order_queue']]);

        Livewire::test(ManagePlans::class)
            ->assertOk()
            ->assertSee($plan->name)
            ->assertSee(Money::format('3.500'))
            ->assertSee(__('app.feature_order_queue'));
    }

    public function test_the_monthly_income_counts_active_shops_only(): void
    {
        $this->shopOnPlan(MerchantStatus::Active, 2);   // 6.000
        $this->shopOnPlan(MerchantStatus::Active, 1);   // 3.000
        $this->shopOnPlan(MerchantStatus::Trial, 5);    // not billed yet
        $this->shopOnPlan(MerchantStatus::Suspended, 5);

        $this->assertSame('9.000', PlatformOverview::monthlyIncome());
    }

    public function test_the_dashboard_shows_what_was_collected_this_month(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 1);
        $today = now(config('t3al.timezone'));
        Payment::query()->create(['merchant_id' => $shop->id, 'amount' => '7.250', 'months' => 1, 'paid_on' => $today]);
        Payment::query()->create(['merchant_id' => $shop->id, 'amount' => '40.000', 'months' => 1, 'paid_on' => $today->copy()->subMonthsNoOverflow(2)]);
        $this->actingAsAdmin();

        $this->get('/admin')->assertOk()->assertSee(Money::format('7.250'));

        $this->assertSame('7.250', PlatformOverview::collected());
        $this->assertSame('40.000', PlatformOverview::collected(2));
    }

    public function test_the_shop_page_opens_with_billing_details(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 2);
        $this->actingAsAdmin();

        $this->get("/admin/merchants/{$shop->id}")
            ->assertOk()
            ->assertSee($shop->name)
            ->assertSee(Money::format('6.000'));
    }

    public function test_a_shop_in_its_last_days_is_listed_with_the_days_left(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 1);
        $shop->update(['paid_until' => now()->addDays(3)]);

        $this->assertTrue(PlatformOverview::endingSoon()->contains($shop));
        $this->assertSame('تبقى 3 أيام', MerchantResource::daysLabel($shop->refresh()));
    }

    public function test_an_old_trial_date_does_not_flag_a_shop_that_has_paid(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 1);
        $shop->update(['trial_ends_at' => now()->addDays(2), 'paid_until' => now()->addMonths(6)]);

        $this->assertFalse(PlatformOverview::endingSoon()->contains($shop));
    }

    public function test_the_shop_page_can_record_a_payment_with_a_notification(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Suspended, 1);
        $this->actingAsAdmin();

        Livewire::test(ViewMerchant::class, ['record' => $shop->getRouteKey()])
            ->callAction('recordPayment', data: [
                'months' => 1,
                'amount' => '3.000',
                'paid_on' => now()->toDateString(),
                'reference' => 'TRF-9',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(MerchantStatus::Active, $shop->refresh()->status);
    }

    public function test_a_payment_recorded_on_the_shop_page_appears_in_the_list_below(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 1);
        $this->actingAsAdmin();

        $payments = Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $shop, 'pageClass' => ViewMerchant::class])
            ->assertCountTableRecords(0);

        Livewire::test(ViewMerchant::class, ['record' => $shop->getRouteKey()])
            ->callAction('recordPayment', data: ['months' => 1, 'amount' => '3.000', 'paid_on' => now()->toDateString()])
            ->assertDispatched('shop-changed')
            ->assertDispatched('refresh-sidebar');

        $payments->dispatch('shop-changed')->assertCanSeeTableRecords($shop->payments);
    }

    public function test_the_payment_amount_follows_the_number_of_months(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 2);
        $this->actingAsAdmin();

        Livewire::test(ViewMerchant::class, ['record' => $shop->getRouteKey()])
            ->mountAction('recordPayment')
            ->assertActionDataSet(['amount' => '6.000'])
            ->fillForm(['months' => 6])
            ->assertActionDataSet(['amount' => '36.000']);
    }

    public function test_the_payments_page_records_a_payment_for_the_chosen_shop(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Trial, 2);
        $otherShop = $this->shopOnPlan(MerchantStatus::Trial, 1);
        $this->actingAsAdmin();

        Livewire::test(ManagePayments::class)
            ->callAction('recordPayment', data: ['months' => 1, 'amount' => '3.000'])
            ->assertHasActionErrors(['merchant_id' => 'required']);
        Livewire::test(ManagePayments::class)
            ->mountAction('recordPayment')
            ->fillForm(['merchant_id' => $shop->id])
            ->fillForm(['months' => 3])
            ->assertActionDataSet(['amount' => '18.000'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertCanSeeTableRecords($shop->payments()->get());

        $this->assertSame('18.000', $shop->payments()->sole()->amount);
        $this->assertSame(MerchantStatus::Active, $shop->refresh()->status);
        $this->assertSame(MerchantStatus::Trial, $otherShop->refresh()->status);
    }

    public function test_a_reopened_shop_stays_open_until_the_chosen_day(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Suspended, 1);
        $shop->update(['paid_until' => now()->subMonth()]);
        $this->actingAsAdmin();

        Livewire::test(ListMerchants::class)
            ->callAction(TestAction::make('activate')->table($shop), ['paid_until' => now('Asia/Bahrain')->addDays(10)->toDateString()])
            ->assertHasNoActionErrors();

        $this->assertTrue($shop->refresh()->isOperational());
        $this->assertSame(10, $shop->daysLeft());
    }

    public function test_saving_a_shop_does_not_move_the_last_day_of_its_period(): void
    {
        // Half past one at night in Bahrain is still the day before on the server's clock.
        $lastDay = Carbon::parse('2030-01-07 01:30', 'Asia/Bahrain')->utc();
        $trial = $this->shopOnPlan(MerchantStatus::Trial, 1);
        $trial->update(['trial_ends_at' => $lastDay]);
        $paid = $this->shopOnPlan(MerchantStatus::Active, 1);
        $paid->update(['paid_until' => $lastDay]);
        $this->actingAsAdmin();

        foreach (['trial_ends_at' => $trial, 'paid_until' => $paid] as $field => $shop) {
            Livewire::test(ListMerchants::class)
                ->mountAction(TestAction::make('edit')->table($shop))
                ->assertActionDataSet([$field => '2030-01-07'])
                ->callMountedAction()
                ->assertHasNoActionErrors();

            $this->assertSame('2030-01-07', $shop->refresh()->periodEndsAt()->setTimezone('Asia/Bahrain')->toDateString(), $field);
        }
    }

    public function test_a_payment_larger_than_any_bill_is_refused(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Trial, 1);
        $this->actingAsAdmin();

        Livewire::test(ListMerchants::class)
            ->callAction(TestAction::make('recordPayment')->table($shop), ['months' => 1, 'amount' => '99999999999'])
            ->assertHasActionErrors(['amount' => 'max']);

        $this->assertSame(0, $shop->payments()->count());
    }

    public function test_extending_a_trial_adds_the_days_to_its_end(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Trial, 1);
        $shop->update(['trial_ends_at' => now()->addDays(3), 'paid_until' => null]);
        $this->actingAsAdmin();

        Livewire::test(ListMerchants::class)
            ->callAction(TestAction::make('extendTrial')->table($shop), ['days' => 7])
            ->assertHasNoActionErrors();

        $this->assertSame(10, $shop->refresh()->daysLeft());
    }

    public function test_the_admin_can_make_a_link_that_sets_a_new_password_for_an_owner(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 1);
        $owner = $this->memberOf($shop, MerchantRole::Owner);
        $this->actingAsAdmin();

        $page = Livewire::test(ViewMerchant::class, ['record' => $shop->getRouteKey()])
            ->callAction('createPasswordLink', data: ['owner' => $owner->id])
            ->assertActionMounted('showPasswordLink');

        $url = $page->get('passwordLink')['url'];
        $page->assertMountedActionModalSee($url);
        $this->assertStringContainsString('/app/password-reset/reset', $url);

        auth()->logout();
        $this->get($url)->assertOk();

        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        Filament::setCurrentPanel('merchant');
        Livewire::test(ResetPassword::class, ['email' => $query['email'], 'token' => $query['token']])
            ->fillForm(['password' => 'a-new-strong-pass', 'passwordConfirmation' => 'a-new-strong-pass'])
            ->call('resetPassword')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('a-new-strong-pass', $owner->refresh()->password));
    }

    public function test_a_link_sent_to_the_admin_cannot_open_the_window_with_a_password_link(): void
    {
        $shop = $this->shopOnPlan(MerchantStatus::Active, 1);
        $this->actingAsAdmin();

        Livewire::test(ViewMerchant::class, ['record' => $shop->getRouteKey()])
            ->call('mountAction', 'showPasswordLink', ['name' => 'Ali', 'url' => 'https://forged.example/reset'])
            ->assertSet('mountedActions', [])
            ->assertDontSee('forged.example');
    }

    public function test_a_plan_with_a_retired_feature_key_can_still_be_saved(): void
    {
        $this->actingAsAdmin();
        $plan = Plan::factory()->create(['features' => ['loyalty_cards', 'apple_wallet']]);

        Livewire::test(ManagePlans::class)
            ->callAction(TestAction::make('edit')->table($plan))
            ->assertHasNoActionErrors();

        $this->assertSame(['loyalty_cards'], $plan->fresh()->features);
    }

    public function test_a_plan_cannot_sell_offers_or_analytics_without_the_cards_they_work_with(): void
    {
        $this->actingAsAdmin();
        $plan = Plan::factory()->create(['features' => ['order_queue']]);
        $edit = TestAction::make('edit')->table($plan);

        Livewire::test(ManagePlans::class)
            ->callAction($edit, ['features' => ['order_queue', 'analytics']])
            ->assertHasActionErrors(['features' => __('app.plan_features_need_cards')]);
        $this->assertSame(['order_queue'], $plan->fresh()->features);

        Livewire::test(ManagePlans::class)
            ->callAction($edit, ['features' => ['loyalty_cards', 'analytics']])
            ->assertHasNoActionErrors();
        $this->assertSame(['loyalty_cards', 'analytics'], $plan->fresh()->features);
    }

    public function test_a_plan_that_shops_are_on_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $used = $this->shopOnPlan(MerchantStatus::Active, 1)->plan;
        $unused = Plan::factory()->create();

        Livewire::test(ManagePlans::class)
            ->assertActionHidden(TestAction::make('delete')->table($used))
            ->assertActionVisible(TestAction::make('delete')->table($unused));
    }
}
