<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\Register;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_shop_login(): void
    {
        $this->get('/app')->assertRedirect('/app/login');
    }

    public function test_a_shop_user_cannot_open_the_admin_panel(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_an_admin_can_open_the_admin_panel(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_capital_letters_in_an_email_change_nothing(): void
    {
        Filament::setCurrentPanel('merchant');
        $user = User::factory()->create(['email' => ' Huda@Example.com']);

        $this->assertSame('huda@example.com', $user->refresh()->email);

        Livewire::test(Register::class)
            ->fillForm(['name' => 'Another', 'email' => 'HUDA@example.com', 'password' => 'secret-pass', 'passwordConfirmation' => 'secret-pass'])
            ->call('register')
            ->assertHasFormErrors(['email' => __('app.email_registered')]);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'Huda@example.com ', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_named_in_plain_words(): void
    {
        Filament::setCurrentPanel('merchant');
        $user = User::factory()->create();

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'not-this-one'])
            ->call('authenticate')
            ->assertHasFormErrors(['email' => __('app.wrong_login')]);

        $this->assertGuest();
    }

    public function test_a_page_left_open_in_another_tab_does_not_bring_the_old_language_back(): void
    {
        $this->withSession(['locale' => 'en'])
            ->withUnencryptedCookie('locale', 'ar')
            ->get('/')
            ->assertOk()
            ->assertSee('<html lang="ar"', false);
    }
}
