<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Filament\Pages\Team;
use App\Mail\TeamInvitation;
use App\Models\AppSetting;
use App\Models\Invitation;
use App\Models\Merchant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class TeamInvitationTest extends TestCase
{
    use RefreshDatabase;

    /** Pulls the plain token out of the sent invitation email. */
    private function tokenFromMail(): string
    {
        $sent = Mail::sent(TeamInvitation::class)->first();

        return basename(parse_url($sent->acceptUrl, PHP_URL_PATH));
    }

    public function test_only_the_owner_can_open_the_team_page(): void
    {
        $merchant = Merchant::factory()->create();

        $this->actingInPanel($this->memberOf($merchant, MerchantRole::Staff), $merchant);
        $this->assertFalse(Team::canAccess());

        $this->actingInPanel($this->memberOf($merchant, MerchantRole::Owner), $merchant);
        $this->assertTrue(Team::canAccess());
    }

    public function test_the_owner_invites_by_email_and_the_invitation_is_emailed(): void
    {
        Mail::fake();
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
        $merchant = Merchant::factory()->create();
        $owner = $this->memberOf($merchant, MerchantRole::Owner);
        $this->actingInPanel($owner, $merchant);

        Livewire::test(Team::class)
            ->callAction('invite', ['email' => 'Cashier@Example.com'])
            ->assertHasNoActionErrors();

        Mail::assertSent(TeamInvitation::class, fn (TeamInvitation $mail) => $mail->hasTo('cashier@example.com'));

        $invitation = Invitation::sole();
        $this->assertSame(MerchantRole::Staff, $invitation->role);
        $this->assertNotSame($this->tokenFromMail(), $invitation->token_hash, 'Only the hash is stored.');
    }

    public function test_a_new_person_accepts_the_invitation_and_becomes_staff(): void
    {
        Mail::fake();
        $merchant = Merchant::factory()->create();
        $owner = $this->memberOf($merchant, MerchantRole::Owner);
        $token = Invitation::issue($merchant, 'new@example.com', MerchantRole::Staff, $owner);

        $this->post("/invite/{$token}", [
            'name' => 'Noor',
            'password' => 'a-strong-pass',
            'password_confirmation' => 'a-strong-pass',
        ])->assertRedirect("/app/{$merchant->slug}");

        $user = User::where('email', 'new@example.com')->sole();
        $this->assertSame(MerchantRole::Staff, $merchant->roleOf($user));
        $this->assertNotNull(Invitation::findByToken($token)->accepted_at);
    }

    public function test_an_expired_invitation_cannot_be_used(): void
    {
        $merchant = Merchant::factory()->create();
        $owner = $this->memberOf($merchant, MerchantRole::Owner);
        $token = Invitation::issue($merchant, 'late@example.com', MerchantRole::Staff, $owner);
        Invitation::findByToken($token)->update(['expires_at' => now()->subMinute()]);

        $this->get("/invite/{$token}")->assertNotFound();
        $this->assertFalse(User::where('email', 'late@example.com')->exists());
    }

    public function test_an_invitation_cannot_be_used_twice(): void
    {
        $merchant = Merchant::factory()->create();
        $owner = $this->memberOf($merchant, MerchantRole::Owner);
        $token = Invitation::issue($merchant, 'once@example.com', MerchantRole::Staff, $owner);

        $payload = ['name' => 'Once', 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'];
        $this->post("/invite/{$token}", $payload)->assertRedirect("/app/{$merchant->slug}");
        $this->post("/invite/{$token}", ['name' => 'Twice', ...$payload])->assertRedirect("/app/{$merchant->slug}");

        $this->assertSame(['Once'], User::where('email', 'once@example.com')->pluck('name')->all());
    }

    public function test_a_resent_invitation_replaces_the_old_token(): void
    {
        $merchant = Merchant::factory()->create();
        $owner = $this->memberOf($merchant, MerchantRole::Owner);
        $old = Invitation::issue($merchant, 'again@example.com', MerchantRole::Staff, $owner);
        $new = Invitation::issue($merchant, 'again@example.com', MerchantRole::Staff, $owner);

        $this->assertSame(1, Invitation::where('email', 'again@example.com')->count());
        $this->get("/invite/{$old}")->assertNotFound();
        $this->get("/invite/{$new}")->assertOk();
    }

    public function test_the_owner_resends_and_cancels_an_invitation_from_the_page(): void
    {
        Mail::fake();
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
        $shop = $this->shopWith();
        $owner = $this->actingAsOwnerOf($shop);
        Invitation::issue($shop, 'waiting@example.com', MerchantRole::Staff, $owner);

        $page = Livewire::test(Team::class)
            ->assertSee('waiting@example.com')
            ->call('resend', Invitation::sole()->id)
            ->assertNotified(__('app.team_invite_sent', ['email' => 'waiting@example.com']));
        Mail::assertSent(TeamInvitation::class, 1);

        $page->callAction(TestAction::make('revoke')->arguments(['invitation' => Invitation::sole()->id]))
            ->assertHasNoActionErrors()
            ->assertDontSee('waiting@example.com');
        $this->assertSame(0, Invitation::count());
    }

    public function test_the_question_before_cancelling_an_invitation_offers_to_keep_it(): void
    {
        $shop = $this->shopWith();
        $owner = $this->actingAsOwnerOf($shop);
        Invitation::issue($shop, 'waiting@example.com', MerchantRole::Staff, $owner);

        Livewire::test(Team::class)
            ->mountAction(TestAction::make('revoke')->arguments(['invitation' => Invitation::sole()->id]))
            ->assertMountedActionModalSee('إبقاء الدعوة');
    }

    public function test_the_owner_removes_a_cashier_but_not_another_owner(): void
    {
        $shop = $this->shopWith();
        $partner = $this->memberOf($shop, MerchantRole::Owner);
        $staff = $this->memberOf($shop, MerchantRole::Staff);
        $this->actingAsOwnerOf($shop);

        Livewire::test(Team::class)
            ->callAction(TestAction::make('remove')->arguments(['member' => $staff->id]))
            ->assertHasNoActionErrors()
            ->call('removeMember', $partner->id);

        $this->assertNull($shop->roleOf($staff));
        $this->assertSame(MerchantRole::Owner, $shop->roleOf($partner));
    }

    public function test_someone_already_in_the_team_keeps_their_role(): void
    {
        $shop = $this->shopWith();
        $owner = $this->memberOf($shop, MerchantRole::Owner);
        $token = Invitation::issue($shop, $owner->email, MerchantRole::Staff, $owner);

        $this->actingAs($owner)->post("/invite/{$token}")->assertRedirect("/app/{$shop->slug}");

        $this->assertSame(MerchantRole::Owner, $shop->roleOf($owner));
    }

    public function test_an_account_joins_only_after_its_own_password_is_given(): void
    {
        $shop = $this->shopWith();
        $person = User::factory()->create();
        $token = Invitation::issue($shop, $person->email, MerchantRole::Staff, $this->memberOf($shop, MerchantRole::Owner));

        $this->get("/invite/{$token}")->assertOk()->assertDontSee('name="password"', false);
        $this->post("/invite/{$token}")
            ->assertRedirect('/app/login')
            ->assertSessionHas('url.intended', url("/invite/{$token}"));

        $this->assertGuest();
        $this->assertNull($shop->roleOf($person), 'Somebody else may have opened the account with this email.');

        $this->actingAs($person)->post("/invite/{$token}")->assertRedirect("/app/{$shop->slug}");
        $this->assertSame(MerchantRole::Staff, $shop->roleOf($person));
    }

    public function test_nobody_joins_on_behalf_of_another_account(): void
    {
        $shop = $this->shopWith();
        $owner = $this->memberOf($shop, MerchantRole::Owner);
        $person = User::factory()->create();
        $token = Invitation::issue($shop, $person->email, MerchantRole::Staff, $owner);

        $this->actingAs($owner)->get("/invite/{$token}")->assertOk()->assertSee($owner->email);
        $this->post("/invite/{$token}")->assertRedirect('/app/login');

        $this->assertGuest();
        $this->assertNull($shop->roleOf($person));
    }

    public function test_a_member_who_opens_the_email_again_is_led_to_the_shop(): void
    {
        $shop = $this->shopWith();
        $token = Invitation::issue($shop, 'noor@example.com', MerchantRole::Staff, $this->memberOf($shop, MerchantRole::Owner));
        $answer = ['name' => 'Noor', 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'];
        $this->post("/invite/{$token}", $answer);

        $this->get("/invite/{$token}")->assertRedirect("/app/{$shop->slug}");

        $shop->users()->detach(User::where('email', 'noor@example.com')->sole());
        $this->get("/invite/{$token}")->assertNotFound();
    }

    public function test_two_presses_on_the_button_open_one_account(): void
    {
        $shop = $this->shopWith();
        $token = Invitation::issue($shop, 'noor@example.com', MerchantRole::Staff, $this->memberOf($shop, MerchantRole::Owner));
        // The other press is answered right after this one has read the invitation.
        Invitation::retrieved(fn (Invitation $invitation) => DB::table('invitations')->where('id', $invitation->id)->update(['accepted_at' => now()]));

        $this->post("/invite/{$token}", ['name' => 'Noor', 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'])
            ->assertRedirect("/invite/{$token}");

        $this->assertFalse(User::where('email', 'noor@example.com')->exists());
    }

    public function test_the_invitation_leads_to_this_site_whatever_address_the_request_claims(): void
    {
        Mail::fake();
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
        config(['app.url' => 'https://t3al.example']);
        $this->actingAsOwnerOf($this->shopWith());
        URL::useOrigin('https://forged.example');

        Livewire::test(Team::class)->callAction('invite', ['email' => 'noor@example.com']);

        $this->assertSame('t3al.example', parse_url(Mail::sent(TeamInvitation::class)->sole()->acceptUrl, PHP_URL_HOST));
    }

    public function test_a_mistake_in_the_invitation_form_is_explained_in_arabic(): void
    {
        $shop = $this->shopWith();
        $token = Invitation::issue($shop, 'new@example.com', MerchantRole::Staff, $this->memberOf($shop, MerchantRole::Owner));

        $this->from("/invite/{$token}")->followingRedirects()
            ->post("/invite/{$token}", ['name' => '', 'password' => 'short', 'password_confirmation' => 'other'])
            ->assertOk()
            ->assertSee(__('validation.required', ['attribute' => __('app.your_name')], 'ar'))
            ->assertSee(__('validation.min.string', ['attribute' => __('validation.attributes.password', [], 'ar'), 'min' => 8], 'ar'));

        $this->assertFalse(User::where('email', 'new@example.com')->exists());
    }
}
