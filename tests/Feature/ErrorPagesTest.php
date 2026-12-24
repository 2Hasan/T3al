<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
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

    /**
     * @return array<string, array{string}>
     */
    public static function impossibleNumbers(): array
    {
        return [
            'letters' => ['abc'],
            'larger than the database can hold' => ['99999999999999999999'],
            'a broken character' => ['a%00b'],
        ];
    }

    #[DataProvider('impossibleNumbers')]
    public function test_an_address_with_an_impossible_number_is_a_missing_page(string $number): void
    {
        $shop = $this->shopWith();

        $this->actingAs($this->memberOf($shop, MerchantRole::Owner))
            ->get("/app/{$shop->slug}/loyalty-programs/{$number}/edit")
            ->assertNotFound();

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get("/admin/merchants/{$number}")
            ->assertNotFound();
    }

    public function test_the_sign_up_page_opens_when_the_plan_in_its_address_cannot_be_read(): void
    {
        $this->shopWith();

        $this->get('/app/register?plan=%FF')->assertOk();
    }

    public function test_an_error_that_keeps_happening_does_not_fill_the_disk(): void
    {
        Log::spy();

        foreach (range(1, 100) as $visit) {
            report(new RuntimeException("Visit {$visit}"));
        }

        Log::shouldHaveReceived('error')->times(30);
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
