<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Models\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_is_explained_in_the_visitors_language(): void
    {
        $this->get('/nothing-here')->assertNotFound()->assertSee('لم نجد هذه الصفحة')->assertSee('dir="rtl"', false);

        $this->withUnencryptedCookie('locale', 'en')->get('/nothing-here')
            ->assertNotFound()
            ->assertSee(__('app.error_404_title', locale: 'en'))
            ->assertSee('dir="ltr"', false);
    }

    public function test_a_page_someone_may_not_open_leads_back_to_their_shop(): void
    {
        $shop = $this->shopWith();

        $this->actingAs($this->memberOf($shop, MerchantRole::Staff))
            ->get("/app/{$shop->slug}/team")
            ->assertForbidden()
            ->assertSee(__('app.error_403_title', locale: 'ar'));
    }

    public function test_every_error_page_can_be_drawn(): void
    {
        config(['app.debug' => false]);
        Route::get('/fails-with/{code}', fn (int $code) => abort($code));

        foreach ([403, 405, 419, 429, 500, 503] as $code) {
            $this->get("/fails-with/{$code}")->assertStatus($code)->assertSee(__('app.error_code', ['code' => $code], 'ar'));
        }
    }

    public function test_an_invitation_that_no_longer_works_says_why(): void
    {
        $shop = $this->shopWith();
        $token = Invitation::issue($shop, 'late@example.com', MerchantRole::Staff, $this->memberOf($shop, MerchantRole::Owner));
        $this->travel(Invitation::VALID_DAYS + 1)->days();

        $this->get("/invite/{$token}")->assertNotFound()->assertSee(__('app.invite_not_valid', locale: 'ar'));
    }
}
