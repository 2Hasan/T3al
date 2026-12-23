<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_is_in_arabic_by_default_and_right_to_left(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(__('app.hero_title', locale: 'ar'))
            ->assertSee('dir="rtl"', false);
    }

    public function test_visitors_can_switch_to_english(): void
    {
        $this->get('/locale/en')->assertRedirect()->assertPlainCookie('locale', 'en');

        $this->withUnencryptedCookie('locale', 'en')->get('/')
            ->assertOk()
            ->assertSee(__('app.hero_title', locale: 'en'))
            ->assertSee('dir="ltr"', false);
    }

    public function test_unsupported_locales_are_rejected(): void
    {
        $this->get('/locale/fr')->assertNotFound();
    }

    public function test_the_prices_come_from_the_plans_on_offer(): void
    {
        Plan::factory()->create(['name' => 'باقة المقاهي', 'price_per_branch' => '4.500']);
        Plan::factory()->create(['name' => 'باقة قديمة', 'is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSee('باقة المقاهي')
            ->assertSee('4.500')
            ->assertDontSee('باقة قديمة');
    }

    public function test_a_guest_is_offered_registration_and_a_member_their_panel(): void
    {
        $this->get('/')->assertOk()->assertSee(url('/app/register'), false);

        $this->actingAs($this->memberOf($this->shopWith(), MerchantRole::Owner))->get('/')
            ->assertOk()
            ->assertSee(__('app.nav_dashboard'))
            ->assertSee('href="'.url('/app').'"', false)
            ->assertDontSee(url('/app/register'), false);

        $this->actingAsAdmin();
        $this->get('/')->assertOk()->assertSee('href="'.url('/admin').'"', false);
    }
}
