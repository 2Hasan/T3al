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
use App\Models\Payment;
use App\Models\User;
use App\Support\PlanFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every page of the shop panel, opened as each person who may or may not see it.
 */
class PanelPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Page => the plan feature it needs, then what the owner, a cashier and the owner of a
     * suspended shop get.
     */
    private const PAGES = [
        '' => [null, 200, 200, 200],
        '/scan-card' => ['loyalty_cards', 200, 200, 403],
        '/orders' => ['order_queue', 200, 200, 403],
        '/loyalty-cards' => ['loyalty_cards', 200, 403, 403],
        '/loyalty-programs' => ['loyalty_cards', 200, 403, 403],
        '/loyalty-programs/create' => ['loyalty_cards', 200, 403, 403],
        '/offers' => ['smart_offers', 200, 403, 403],
        '/analytics' => ['analytics', 200, 403, 403],
        '/activity-log' => ['loyalty_cards', 200, 403, 403],
        '/team' => [null, 200, 403, 403],
        '/branches' => [null, 200, 403, 403],
        '/profile' => [null, 200, 404, 200],
        '/subscription' => [null, 200, 403, 200],
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return collect(self::PAGES)->map(fn (array $rules, string $page): array => [$page])->all();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pagesSoldPerPlan(): array
    {
        return collect(self::PAGES)
            ->filter(fn (array $rules): bool => $rules[0] !== null)
            ->map(fn (array $rules, string $page): array => [$page, $rules[0]])
            ->all();
    }

    private function busyShop(): Merchant
    {
        $shop = $this->shopWith();
        $shop->branches()->create(['name' => 'السيف']);
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $card = LoyaltyCard::factory()->create(['loyalty_program_id' => $program->id]);
        app(AddStamp::class)->handle($card, $this->memberOf($shop, MerchantRole::Staff), 3);
        Offer::factory()->create(['merchant_id' => $shop->id]);
        Offer::factory()->birthday()->create(['merchant_id' => $shop->id]);
        Offer::factory()->winBack()->create(['merchant_id' => $shop->id]);
        Payment::query()->create(['merchant_id' => $shop->id, 'plan_id' => $shop->plan_id, 'amount' => '3.000', 'months' => 1, 'paid_on' => now()]);

        foreach (OrderStatus::cases() as $status) {
            Order::factory()->create(['merchant_id' => $shop->id, 'loyalty_card_id' => $card->id, 'status' => $status, 'ready_at' => now(), 'collected_at' => now()]);
        }

        return $shop;
    }

    #[DataProvider('pages')]
    public function test_a_page_opens_for_the_people_who_may_see_it(string $page): void
    {
        [, $owner, $staff] = self::PAGES[$page];
        $shop = $this->busyShop();

        $this->actingAs($this->memberOf($shop, MerchantRole::Owner))->get("/app/{$shop->slug}{$page}")->assertStatus($owner);
        $this->actingAs($this->memberOf($shop, MerchantRole::Staff))->get("/app/{$shop->slug}{$page}")->assertStatus($staff);
    }

    #[DataProvider('pages')]
    public function test_a_page_opens_in_a_new_shop_that_has_no_data_yet(string $page): void
    {
        $shop = $this->shopWith();
        $this->actingAs($this->memberOf($shop, MerchantRole::Owner));

        $this->get("/app/{$shop->slug}{$page}")->assertOk();
        $inEnglish = $this->withUnencryptedCookie('locale', 'en')->get("/app/{$shop->slug}{$page}")->assertOk();
        $this->assertMatchesRegularExpression('/<html\s+lang="en"\s+dir="ltr"/', $inEnglish->getContent());
    }

    #[DataProvider('pages')]
    public function test_a_suspended_shop_keeps_only_what_the_owner_needs_to_come_back(string $page): void
    {
        $shop = $this->busyShop();
        $shop->update(['status' => MerchantStatus::Suspended]);
        $this->actingAs($this->memberOf($shop, MerchantRole::Owner));

        $this->get("/app/{$shop->slug}{$page}")->assertStatus(self::PAGES[$page][3]);
    }

    #[DataProvider('pagesSoldPerPlan')]
    public function test_a_tool_missing_from_the_plan_is_closed_and_not_in_the_menu(string $page, string $feature): void
    {
        $shop = $this->shopWith(array_values(array_diff(PlanFeatures::keys(), [$feature])));
        $this->actingAs($this->memberOf($shop, MerchantRole::Owner));

        $this->get("/app/{$shop->slug}{$page}")->assertForbidden();
        $this->get("/app/{$shop->slug}")->assertOk()->assertDontSee("/app/{$shop->slug}{$page}\"", false);
    }

    public function test_the_customer_and_card_design_pages_open_for_the_owner_only(): void
    {
        $shop = $this->busyShop();
        $card = $shop->loyaltyCards()->sole();
        $pages = ["/loyalty-cards/{$card->code}", "/loyalty-programs/{$card->loyalty_program_id}/edit"];

        $this->actingAs($this->memberOf($shop, MerchantRole::Owner));
        foreach ($pages as $page) {
            $this->get("/app/{$shop->slug}{$page}")->assertOk();
        }

        $this->actingAs($this->memberOf($shop, MerchantRole::Staff));
        foreach ($pages as $page) {
            $this->get("/app/{$shop->slug}{$page}")->assertForbidden();
        }
    }

    public function test_a_shop_stops_at_the_end_of_its_last_day_even_without_the_nightly_job(): void
    {
        $shop = $this->shopWith(attributes: ['status' => MerchantStatus::Active, 'paid_until' => now('Asia/Bahrain')->startOfDay()->utc()]);
        $this->actingAs($this->memberOf($shop, MerchantRole::Staff));

        $this->get("/app/{$shop->slug}/scan-card")->assertOk();

        $this->travelTo(now('Asia/Bahrain')->addDay()->startOfDay()->addMinute());
        $this->get("/app/{$shop->slug}/scan-card")->assertForbidden();
    }

    public function test_someone_removed_from_the_team_cannot_come_back_to_the_shop(): void
    {
        $shop = $this->shopWith();
        $staff = $this->memberOf($shop, MerchantRole::Staff);
        $this->actingAs($staff)->get("/app/{$shop->slug}")->assertOk();

        $shop->users()->detach($staff);

        $this->actingAs($staff->fresh())->get("/app/{$shop->slug}")->assertNotFound();
    }

    public function test_a_new_person_without_a_shop_is_asked_to_register_one(): void
    {
        $this->actingAs(User::factory()->create())->get('/app')->assertRedirect('/app/new');
    }

    public function test_the_admin_pages_open_with_and_without_shops(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $pages = ['', '/merchants', '/payments', '/plans', '/billing-settings', '/mail-settings', '/system-status', '/profile'];

        foreach ($pages as $page) {
            $this->actingAs($admin)->get('/admin'.$page)->assertOk();
        }

        $shop = $this->busyShop();

        foreach ([...$pages, "/merchants/{$shop->id}"] as $page) {
            $this->actingAs($admin)->get('/admin'.$page)->assertOk();
        }
    }
}
