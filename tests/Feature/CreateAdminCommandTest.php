<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_administrator_who_can_open_the_admin_panel(): void
    {
        $this->artisan('admin:create', ['email' => 'Boss@Example.com', '--name' => 'Boss'])
            ->expectsQuestion('Password for boss@example.com', 'a-strong-pass')
            ->assertSuccessful();

        $admin = User::sole();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('a-strong-pass', $admin->password));
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_it_gives_an_existing_person_access_with_a_new_password(): void
    {
        $user = User::factory()->create(['name' => 'Same person']);

        $this->artisan('admin:create', ['email' => $user->email])
            ->expectsQuestion('Password for '.$user->email, 'a-strong-pass')
            ->assertSuccessful();

        $this->assertTrue($user->refresh()->is_admin);
        $this->assertSame('Same person', $user->name);
        $this->assertTrue(Hash::check('a-strong-pass', $user->password));
    }

    public function test_it_refuses_something_that_is_not_an_email_address(): void
    {
        $this->artisan('admin:create', ['email' => 'boss'])->assertFailed();

        $this->assertSame(0, User::count());
    }
}
