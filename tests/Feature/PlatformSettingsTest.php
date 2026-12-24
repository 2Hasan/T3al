<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Filament\Admin\Pages\BillingSettings;
use App\Filament\Admin\Pages\MailSettings;
use App\Mail\TestMessage;
use App\Models\AppSetting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\MailSettings as SavedMail;
use App\Support\SupportContact;
use App\Support\SystemHealth;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function stateOf(string $check): string
    {
        return collect(SystemHealth::checks())->firstWhere('key', $check)['state'];
    }

    public function test_the_payment_details_reach_the_shops_subscription_page(): void
    {
        $this->actingAsAdmin();

        Livewire::test(BillingSettings::class)
            ->fillForm(['whatsapp' => '3612 3456', 'bank_name' => 'Bank of Bahrain', 'iban' => 'bh29 bmag 1299 1234 5678 90'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('app.saved'));

        $shop = $this->shopWith();
        $this->actingAs($this->memberOf($shop, MerchantRole::Owner))
            ->get("/app/{$shop->slug}/subscription")
            ->assertOk()
            ->assertSee('Bank of Bahrain')
            ->assertSee('BH29BMAG1299123456')
            ->assertSee('https://wa.me/97336123456', false);
    }

    public function test_the_whatsapp_number_can_be_typed_on_an_arabic_keyboard(): void
    {
        $this->actingAsAdmin();

        Livewire::test(BillingSettings::class)
            ->fillForm(['whatsapp' => '٣٦١٢ ٣٤٥٦'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('3612 3456', SupportContact::details()['whatsapp']);
        $this->assertStringStartsWith('https://wa.me/97336123456?', SupportContact::whatsappUrl('hi'));
    }

    public function test_a_mistyped_iban_is_refused(): void
    {
        $this->actingAsAdmin();

        Livewire::test(BillingSettings::class)
            ->fillForm(['iban' => '12345'])
            ->call('save')
            ->assertHasFormErrors(['iban']);

        $this->assertFalse(SupportContact::hasBankDetails());
    }

    public function test_the_mail_settings_are_saved_without_showing_the_password_again(): void
    {
        $this->actingAsAdmin();

        Livewire::test(MailSettings::class)
            ->fillForm(['host' => 'smtp.example.com', 'port' => 465, 'encryption' => 'ssl', 'username' => 'mailer', 'password' => 'secret-pass', 'from_name' => 'T3al', 'from_address' => 'hello@example.com'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.password', '');

        $this->assertSame('secret-pass', AppSetting::mail()['password']);
        $this->get('/admin/mail-settings')->assertOk()->assertDontSee('secret-pass');
    }

    public function test_a_test_email_goes_to_the_address_the_admin_types(): void
    {
        Mail::fake();
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'password' => '', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
        $this->actingAsAdmin();

        Livewire::test(MailSettings::class)
            ->callAction('sendTest', ['email' => 'me@example.com'])
            ->assertNotified(__('app.mail_test_sent'));

        Mail::assertSent(TestMessage::class, fn (TestMessage $mail): bool => $mail->hasTo('me@example.com'));
    }

    public function test_a_failed_test_email_says_what_to_check_and_what_the_server_answered(): void
    {
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'shop', 'password' => 'wrong', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
        Mail::shouldReceive('to->send')->andThrow(new TransportException('Failed to authenticate on SMTP server with username "<b>shop</b>".'));
        $this->actingAsAdmin();

        Livewire::test(MailSettings::class)
            ->callAction('sendTest', ['email' => 'me@example.com'])
            ->assertNotified(
                Notification::make()
                    ->title(__('app.mail_test_failed'))
                    ->body(e(__('app.mail_test_wrong_login')).'<br><small dir="ltr">Failed to authenticate on SMTP server with username &quot;&lt;b&gt;shop&lt;/b&gt;&quot;.</small>')
                    ->danger()
                    ->persistent(),
            );
    }

    public function test_settings_saved_with_an_older_app_key_are_asked_for_again(): void
    {
        AppSetting::storeMail(['host' => 'smtp.example.com']);
        DB::table('app_settings')->update(['value' => 'unreadable']);

        $this->assertSame([], AppSetting::mail());
        $this->assertFalse(SavedMail::isConfigured());
        $this->actingAsAdmin();
        $this->get('/admin/mail-settings')->assertOk();

        AppSetting::storeMail(['host' => 'smtp.new.example.com']);
        $this->assertSame('smtp.new.example.com', AppSetting::mail()['host']);
    }

    public function test_the_system_page_warns_about_an_admin_who_still_has_the_demo_password(): void
    {
        $admin = $this->actingAsAdmin();
        $this->assertSame('bad', $this->stateOf('admin_password'));

        $admin->update(['password' => 'something-else-entirely']);
        $this->assertSame('good', $this->stateOf('admin_password'));

        User::factory()->create();
        $this->assertSame('good', $this->stateOf('admin_password'), 'Shop accounts are not checked here.');
    }

    public function test_the_system_page_warns_when_emails_would_lead_to_another_address(): void
    {
        config(['app.url' => 'https://old.example']);
        $this->assertSame('bad', $this->stateOf('address'));

        config(['app.url' => 'https://'.request()->getHost()]);
        $this->assertSame('good', $this->stateOf('address'));
    }

    public function test_the_system_page_warns_until_the_site_runs_as_a_public_one(): void
    {
        config(['app.debug' => false]);
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->assertSame('bad', $this->stateOf('debug'));

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertSame('good', $this->stateOf('debug'));

        config(['app.debug' => true]);
        $this->assertSame('bad', $this->stateOf('debug'));
    }

    public function test_the_system_page_notices_when_the_scheduler_stops(): void
    {
        $this->assertSame('bad', $this->stateOf('scheduler'));

        SystemHealth::beat();
        $this->assertSame('good', $this->stateOf('scheduler'));

        $this->travel(30)->minutes();
        $this->assertSame('bad', $this->stateOf('scheduler'));
    }

    public function test_the_system_page_warns_when_new_shops_would_get_no_plan(): void
    {
        $this->assertSame('bad', $this->stateOf('plans'));

        $this->shopWith();
        $this->assertSame('good', $this->stateOf('plans'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function commandsThatCacheTheConfig(): array
    {
        return ['optimize' => ['optimize'], 'config:cache' => ['config:cache']];
    }

    #[DataProvider('commandsThatCacheTheConfig')]
    public function test_saved_secrets_are_not_copied_into_the_config_cache(string $command): void
    {
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'username' => 'mailer', 'password' => 'secret', 'encryption' => 'tls', 'from_address' => '', 'from_name' => '']);
        AppSetting::store(AppSetting::GOOGLE_WALLET, ['issuer_id' => '1', 'service_account_key' => 'secret', 'offered' => true]);
        $argv = $_SERVER['argv'];

        try {
            $_SERVER['argv'] = ['artisan', $command];
            (new AppServiceProvider($this->app))->boot();
        } finally {
            $_SERVER['argv'] = $argv;
        }

        $this->assertNotContains('secret', Arr::dot(config()->all()));
    }
}
