<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Auth\ResetPassword;
use App\Models\AppSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('merchant');
    }

    private function mailIsConfigured(): void
    {
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
    }

    /**
     * The emails that really left, with their subject, text and addresses.
     *
     * @return Collection<int, SentMessage>
     */
    private function sentEmails(): Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    public function test_the_link_is_sent_at_once_even_when_the_server_has_no_queue_worker(): void
    {
        $this->mailIsConfigured();
        config(['queue.default' => 'database']);
        $user = User::factory()->create();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $email = $this->sentEmails()->sole()->getOriginalMessage();
        $this->assertSame($user->email, $email->getTo()[0]->getAddress());
        $this->assertSame(__('app.reset_mail_subject'), $email->getSubject());
        $this->assertStringContainsString('/app/password-reset/reset', $email->getTextBody());
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_the_email_leads_to_this_site_whatever_address_the_request_claims(): void
    {
        $this->mailIsConfigured();
        config(['app.url' => 'https://t3al.example']);
        $user = User::factory()->create();
        URL::useOrigin('https://forged.example');

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request');

        $email = $this->sentEmails()->sole()->getOriginalMessage();
        $this->assertStringContainsString('://t3al.example/app/password-reset/reset', $email->getTextBody());
        $this->assertStringNotContainsString('forged.example', $email->getTextBody().$email->getHtmlBody());
    }

    public function test_someone_who_mistypes_their_email_is_told_so(): void
    {
        $this->mailIsConfigured();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'nobody@example.com'])
            ->call('request')
            ->assertNotified(__('passwords.user'));

        $this->assertCount(0, $this->sentEmails());
    }

    public function test_correcting_the_new_password_does_not_lock_the_person_out(): void
    {
        $user = User::factory()->create();
        $page = Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => Password::broker()->createToken($user)]);

        foreach (range(1, 3) as $mistake) {
            $page->fillForm(['password' => 'a-new-password', 'passwordConfirmation' => 'another'])
                ->call('resetPassword')
                ->assertHasFormErrors(['password']);
        }

        $page->fillForm(['password' => 'a-new-password', 'passwordConfirmation' => 'a-new-password'])
            ->call('resetPassword')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('a-new-password', $user->refresh()->password));
    }

    public function test_without_email_settings_the_person_is_told_what_to_do(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertNotified(__('app.reset_mail_unavailable'));

        $this->assertCount(0, $this->sentEmails());
        Queue::assertNothingPushed();
    }
}
