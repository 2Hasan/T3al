<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Actions\ReverseCardActivity;
use App\Enums\MerchantRole;
use App\Enums\OfferType;
use App\Filament\Pages\Analytics;
use App\Filament\Resources\Offers\Pages\ManageOffers;
use App\Models\CardActivity;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\User;
use App\Support\Birthday;
use App\Support\ShopAnalytics;
use App\Support\StampOffers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OffersAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Bahrain';

    private function shop(array $features = ['loyalty_cards', 'smart_offers', 'analytics']): Merchant
    {
        $plan = Plan::factory()->create(['features' => $features]);

        return Merchant::factory()->create(['plan_id' => $plan->id, 'timezone' => self::TZ]);
    }

    private function card(Merchant $shop, array $customer = [], array $card = []): LoyaltyCard
    {
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id, 'stamps_required' => 10]);
        $customer = Customer::factory()->create(array_merge(['merchant_id' => $shop->id], $customer));

        return LoyaltyCard::factory()->create(array_merge([
            'merchant_id' => $shop->id,
            'loyalty_program_id' => $program->id,
            'customer_id' => $customer->id,
            'stamps' => 0,
        ], $card));
    }

    private function staff(Merchant $shop): User
    {
        $user = User::factory()->create();
        $shop->users()->attach($user, ['role' => MerchantRole::Staff->value]);

        return $user;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TZ);
    }

    public function test_a_multiplier_on_todays_weekday_doubles_the_stamp(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Double today', 'type' => OfferType::Multiplier, 'multiplier' => 2, 'weekdays' => [$this->today()->dayOfWeek], 'bonus_stamps' => 1, 'is_active' => true]);
        $card = $this->card($shop);

        $card = app(AddStamp::class)->handle($card, $this->staff($shop), 1);

        $this->assertSame(2, $card->stamps);
    }

    public function test_a_multiplier_does_not_apply_on_other_weekdays(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Other day', 'type' => OfferType::Multiplier, 'multiplier' => 3, 'weekdays' => [($this->today()->dayOfWeek + 1) % 7], 'bonus_stamps' => 1, 'is_active' => true]);
        $card = $this->card($shop);

        $card = app(AddStamp::class)->handle($card, $this->staff($shop), 1);

        $this->assertSame(1, $card->stamps);
    }

    public function test_a_customer_who_has_been_away_gets_bonus_stamps_on_return(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Come back', 'type' => OfferType::WinBack, 'inactive_days' => 30, 'bonus_stamps' => 2, 'is_active' => true]);
        $card = $this->card($shop, card: ['last_visit_at' => now()->subDays(40)]);

        $card = app(AddStamp::class)->handle($card, $this->staff($shop), 1);

        $this->assertSame(3, $card->stamps);
    }

    public function test_a_recent_visitor_gets_no_win_back_bonus(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Come back', 'type' => OfferType::WinBack, 'inactive_days' => 30, 'bonus_stamps' => 2, 'is_active' => true]);
        $card = $this->card($shop, card: ['last_visit_at' => now()->subDays(3)]);

        $card = app(AddStamp::class)->handle($card, $this->staff($shop), 1);

        $this->assertSame(1, $card->stamps);
    }

    public function test_the_birthday_bonus_is_given_once_a_year(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Birthday', 'type' => OfferType::Birthday, 'bonus_stamps' => 2, 'is_active' => true]);
        $today = $this->today();
        $card = $this->card($shop, customer: ['birthday' => Birthday::date($today->day, $today->month)]);
        $staff = $this->staff($shop);

        $card = app(AddStamp::class)->handle($card, $staff, 1);
        $this->assertSame(3, $card->stamps);
        $this->assertNotNull($card->birthday_bonus_at);

        $card = app(AddStamp::class)->handle($card, $staff, 1);
        $this->assertSame(4, $card->stamps, 'The second visit the same year gets no birthday bonus.');
    }

    public function test_someone_born_on_29_february_gets_the_birthday_bonus_every_year(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Birthday', 'type' => OfferType::Birthday, 'bonus_stamps' => 2, 'is_active' => true]);
        $card = $this->card($shop, customer: ['birthday' => '2000-02-29']);
        $hasGift = fn (string $date): bool => StampOffers::bonusFor($card, $shop, 1, CarbonImmutable::parse($date.' 12:00', $shop->timezone))['birthday'];

        $this->assertTrue($hasGift('2027-02-28'));
        $this->assertFalse($hasGift('2028-02-28'));
        $this->assertTrue($hasGift('2028-02-29'));
    }

    public function test_offers_do_nothing_without_the_smart_offers_feature(): void
    {
        $shop = $this->shop(['loyalty_cards']);
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Double always', 'type' => OfferType::Multiplier, 'multiplier' => 2, 'bonus_stamps' => 1, 'is_active' => true]);
        $card = $this->card($shop);

        $card = app(AddStamp::class)->handle($card, $this->staff($shop), 1);

        $this->assertSame(1, $card->stamps);
    }

    public function test_inactive_offers_are_ignored(): void
    {
        $shop = $this->shop();
        Offer::create(['merchant_id' => $shop->id, 'name' => 'Off', 'type' => OfferType::Multiplier, 'multiplier' => 3, 'bonus_stamps' => 1, 'is_active' => false]);
        $card = $this->card($shop);

        $card = app(AddStamp::class)->handle($card, $this->staff($shop), 1);

        $this->assertSame(1, $card->stamps);
    }

    public function test_the_figures_count_what_the_till_recorded(): void
    {
        $shop = $this->shop();
        $staff = $this->staff($shop);
        $card = $this->card($shop);
        app(AddStamp::class)->handle($card, $staff, 2);

        $figures = ShopAnalytics::for($shop);

        $this->assertSame(2, $figures['totals']['stamps']);
        $this->assertSame(1, $figures['totals']['visits']);
        $this->assertSame(1, $figures['totals']['active_customers']);
        $this->assertSame(0, $figures['previous']['stamps']);
        $this->assertCount(30, $figures['timeline']);
        $this->assertSame(2, last($figures['timeline'])['value'], 'The last column is today.');
        $this->assertCount(7, $figures['weekdays']);
        $this->assertTrue($card->is($figures['top_customers']->sole()['card']));
    }

    public function test_an_undone_stamp_is_left_out_of_the_figures(): void
    {
        $shop = $this->shop();
        $staff = $this->staff($shop);
        $card = $this->card($shop);
        app(AddStamp::class)->handle($card, $staff, 2);
        app(ReverseCardActivity::class)->handle($card->activities()->sole(), $staff);

        $figures = ShopAnalytics::for($shop);

        $this->assertSame(0, $figures['totals']['stamps']);
        $this->assertSame(0, ShopAnalytics::week($shop)['total']);
        $this->assertCount(0, $figures['top_customers']);
    }

    public function test_the_returning_rate_looks_at_the_customers_of_the_period(): void
    {
        $shop = $this->shop();
        $regular = $this->card($shop);
        $newcomer = $this->card($shop);
        $gone = $this->card($shop);

        foreach ([[$regular, 40], [$regular, 2], [$newcomer, 1], [$gone, 80], [$gone, 70]] as [$card, $daysAgo]) {
            CardActivity::factory()->create(['loyalty_card_id' => $card->id, 'created_at' => now()->subDays($daysAgo)]);
        }

        $this->assertSame(50, ShopAnalytics::for($shop)['returning_rate'], 'One of the two customers of this month had come before.');
    }

    public function test_a_good_customer_who_stopped_coming_is_listed_with_a_ready_message(): void
    {
        $shop = $this->shop();
        $absent = $this->card($shop, ['name' => 'Huda'], ['last_visit_at' => now()->subDays(45), 'lifetime_stamps' => 30]);
        $this->card($shop, [], ['last_visit_at' => now()->subDays(3), 'lifetime_stamps' => 50]);
        $this->actingAsOwnerOf($shop);

        $this->assertTrue($absent->is(ShopAnalytics::for($shop)['absent_customers']->sole()));
        Livewire::test(Analytics::class)->assertSee('Huda')->assertSee('https://wa.me/'.$absent->customer->phone, false);
    }

    public function test_the_analytics_page_ignores_a_period_that_is_not_offered(): void
    {
        $this->actingAsOwnerOf($this->shop());

        Livewire::withQueryParams(['days' => 5000])->test(Analytics::class)
            ->assertOk()
            ->assertSet('period', ShopAnalytics::DEFAULT_PERIOD);
    }

    public function test_an_owner_creates_an_offer_and_the_till_applies_it(): void
    {
        $shop = $this->shop();
        $card = $this->card($shop);
        $this->actingAsOwnerOf($shop);

        Livewire::test(ManageOffers::class)
            ->callAction('create', [
                'type' => OfferType::Multiplier->value,
                'name' => 'Triple stamps',
                'multiplier' => 3,
                'weekdays' => [],
                'is_active' => true,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Triple stamps');

        $this->assertSame(3, app(AddStamp::class)->handle($card, $this->staff($shop), 1)->stamps);
    }

    public function test_only_the_owner_sees_the_analytics(): void
    {
        $shop = $this->shop();

        $this->actingAsStaffOf($shop);
        $this->assertFalse(Analytics::canAccess());

        $this->actingAsOwnerOf($shop);
        $this->assertTrue(Analytics::canAccess());
    }
}
