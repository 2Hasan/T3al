<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Filament\Pages\ScanCard;
use App\Filament\Pages\Team;
use App\Filament\Resources\LoyaltyCards\Pages\ViewLoyaltyCard;
use App\Mail\TeamInvitation;
use App\Models\AppSetting;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_carry_the_security_headers(): void
    {
        $response = $this->get('/app/login');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_an_owner_has_one_daily_limit_of_invitations_for_all_their_shops(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
        [$first, $second] = Merchant::factory()->count(2)->create();
        $owner = $this->memberOf($first, MerchantRole::Owner);
        $second->users()->attach($owner, ['role' => MerchantRole::Owner->value]);

        $this->actingInPanel($owner, $first);
        foreach (range(1, Team::INVITES_PER_DAY) as $number) {
            Livewire::test(Team::class)->callAction('invite', ['email' => "person{$number}@example.com"]);
        }

        $this->actingInPanel($owner, $second);
        Livewire::test(Team::class)
            ->callAction('invite', ['email' => 'late@example.com'])
            ->assertNotified(__('app.team_invite_limit', ['max' => Team::INVITES_PER_DAY]));

        Mail::assertSent(TeamInvitation::class, Team::INVITES_PER_DAY);
    }

    public function test_the_owner_can_renew_a_card_link_and_the_old_link_stops_working(): void
    {
        $card = LoyaltyCard::factory()->create();
        $oldCode = $card->code;
        $this->actingAsOwnerOf($card->merchant);

        Livewire::test(ViewLoyaltyCard::class, ['record' => $oldCode])
            ->callAction('rotateLink')
            ->assertHasNoActionErrors();

        $this->get("/c/{$oldCode}")->assertNotFound();
        $this->get('/c/'.$card->fresh()->code)->assertOk();
    }

    public function test_staff_cannot_renew_a_card_link(): void
    {
        $card = LoyaltyCard::factory()->create();
        $code = $card->code;
        $this->actingAsStaffOf($card->merchant);

        Livewire::test(ViewLoyaltyCard::class, ['record' => $code])->assertForbidden();

        $this->assertSame($code, $card->refresh()->code);
    }

    public function test_card_lookups_are_limited_per_staff_member(): void
    {
        $shop = Merchant::factory()->create();
        $staff = $this->memberOf($shop, MerchantRole::Staff);
        $this->actingInPanel($staff, $shop);

        for ($i = 0; $i < 30; $i++) {
            RateLimiter::hit('lookup:'.$staff->id, 60);
        }

        Livewire::test(ScanCard::class)->set('search', 'ANYCODE123')->call('lookup')->assertSet('cardId', null);
    }

    public function test_is_admin_cannot_be_set_through_mass_assignment(): void
    {
        $user = User::create(['name' => 'Mallory', 'email' => 'mallory@example.com', 'password' => 'a-strong-pass', 'is_admin' => true]);

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_the_public_card_page_is_rate_limited(): void
    {
        $shop = Merchant::factory()->create();
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $card = LoyaltyCard::factory()->create(['merchant_id' => $shop->id, 'loyalty_program_id' => $program->id]);

        for ($i = 0; $i < 60; $i++) {
            $this->get("/c/{$card->code}");
        }

        $this->get("/c/{$card->code}")->assertStatus(429);
    }

    public function test_customers_who_share_an_address_do_not_block_each_other(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $cards = LoyaltyCard::factory()->count(3)->create(['merchant_id' => $program->merchant_id, 'loyalty_program_id' => $program->id]);

        foreach ($cards as $card) {
            for ($i = 0; $i < 25; $i++) {
                $this->get("/c/{$card->code}")->assertOk();
            }
        }
    }
}
