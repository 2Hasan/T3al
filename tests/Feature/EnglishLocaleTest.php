<?php

namespace Tests\Feature;

use App\Models\LoyaltyCard;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnglishLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile-pass.apple.certificate_path' => '/path/to/certificate.p12']);
    }

    public function test_the_customer_card_page_renders_in_english(): void
    {
        $card = LoyaltyCard::factory()->withStamps(3)->create();

        $this->withUnencryptedCookie('locale', 'en')->get(route('cards.show', $card))
            ->assertOk()
            ->assertSee(trans_choice('app.card_stamps_left', 7, ['count' => 7], 'en'))
            ->assertSee('Add to Apple Wallet', false)
            ->assertDontSee('إضافة إلى Apple Wallet', false);
    }

    public function test_the_card_page_is_left_to_right_in_english(): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->withUnencryptedCookie('locale', 'en')->get(route('cards.show', $card))
            ->assertSee('<html lang="en" dir="ltr"', false);
    }

    public function test_the_card_page_stays_in_arabic_by_default(): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->get(route('cards.show', $card))
            ->assertOk()
            ->assertSee('إضافة إلى Apple Wallet', false);
    }

    public function test_a_plan_shows_its_english_name_only_when_it_has_one(): void
    {
        $plan = Plan::factory()->create(['name' => 'الكاملة', 'name_en' => 'Complete']);
        $this->assertSame('الكاملة', $plan->label());

        app()->setLocale('en');
        $this->assertSame('Complete', $plan->label());
        $this->assertSame('الأساسية', Plan::factory()->create(['name' => 'الأساسية'])->label());
    }

    public function test_every_translation_key_exists_in_both_languages(): void
    {
        $arabic = array_keys(require lang_path('ar/app.php'));
        $english = array_keys(require lang_path('en/app.php'));

        $this->assertSame([], array_diff($arabic, $english));
        $this->assertSame([], array_diff($english, $arabic));
    }
}
