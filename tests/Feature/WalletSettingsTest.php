<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\WalletSettings;
use App\Models\AppSetting;
use App\Models\LoyaltyProgram;
use App\Providers\AppServiceProvider;
use App\Support\AppleWallet;
use App\Support\GoogleWallet;
use App\Support\SystemHealth;
use App\Support\WalletSettings as SavedWallets;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassDevice;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassRegistration;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Tests\AppleAuthority;
use Tests\TestCase;

/**
 * The page where the platform is connected to Apple Wallet and Google Wallet.
 */
class WalletSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = '3388000000000000001';

    private const SERVICE_EMAIL = 'cards@shop-cards.iam.gserviceaccount.com';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://cards.example.com']);
        Http::preventStrayRequests();
        AppleAuthority::trust();
        $this->actingAsAdmin();
    }

    /**
     * Livewire keeps a note with the name and size of each upload for a day. The file itself has to go.
     */
    private function assertNoUploadIsLeft(): void
    {
        $files = array_filter(FileUploadConfiguration::storage()->allFiles(), fn (string $path): bool => ! str_ends_with($path, '.json'));

        $this->assertSame([], $files, 'The uploaded file does not stay on the server.');
    }

    private function upload(string $contents, string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    /**
     * Downloads the request file and lets Apple sign it.
     */
    private function certificateFromApple(): string
    {
        Livewire::test(WalletSettings::class)->callAction('downloadRequest');

        return AppleAuthority::certificateFor(SavedWallets::apple()['pending_key']);
    }

    private function appleAnswers(string $reason, int $status = 400): void
    {
        Http::fake(['api.push.apple.com/*' => Http::response(['reason' => $reason], $status)]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function googleKey(array $changes = []): string
    {
        return json_encode([
            'type' => 'service_account',
            'project_id' => 'shop-cards',
            'client_email' => self::SERVICE_EMAIL,
            'private_key' => AppleAuthority::privateKey(),
            ...$changes,
        ]);
    }

    private function connectGoogle(): void
    {
        GoogleWallet::connect(self::ISSUER, $this->googleKey());
        cache()->put('mobile-pass.google.access-token', 'test-token', 3600);
    }

    public function test_the_request_file_is_made_for_a_key_that_stays_on_the_server(): void
    {
        $page = Livewire::test(WalletSettings::class)
            ->callAction('downloadRequest')
            ->assertFileDownloaded('T3al.certSigningRequest');

        $request = base64_decode($page->effects['download']['content']);
        $savedKey = openssl_pkey_get_details(openssl_pkey_get_private(SavedWallets::apple()['pending_key']));

        $this->assertStringNotContainsString('PRIVATE KEY', $request);
        $this->assertSame(2048, $savedKey['bits']);
        $this->assertSame($savedKey['key'], openssl_pkey_get_details(openssl_csr_get_public_key($request))['key']);
    }

    public function test_a_second_download_does_not_spoil_the_first_request(): void
    {
        $certificate = $this->certificateFromApple();
        Livewire::test(WalletSettings::class)->callAction('downloadRequest');
        $this->appleAnswers('BadDeviceToken');

        Livewire::test(WalletSettings::class)
            ->callAction('uploadCertificate', ['file' => $this->upload($certificate, 'pass.cer')])
            ->assertHasNoActionErrors();

        $this->assertTrue(AppleWallet::isConfigured());
    }

    public function test_the_certificate_from_apple_turns_the_wallet_on(): void
    {
        $certificate = $this->certificateFromApple();
        $this->appleAnswers('BadDeviceToken');

        Livewire::test(WalletSettings::class)
            ->callAction('uploadCertificate', ['file' => $this->upload($certificate, 'pass.cer')])
            ->assertHasNoActionErrors()
            ->assertNotified(__('app.wallet_apple_saved'))
            ->assertSee(AppleAuthority::TYPE)
            ->assertSee(AppleAuthority::TEAM);

        $this->assertTrue(AppleWallet::isOffered());
        $this->assertSame(AppleAuthority::TYPE, config('mobile-pass.apple.type_identifier'));
        $this->assertNoUploadIsLeft();
    }

    public function test_a_certificate_is_kept_even_when_apple_cannot_be_reached_yet(): void
    {
        $certificate = $this->certificateFromApple();
        Http::fake(['api.push.apple.com/*' => Http::failedConnection()]);

        Livewire::test(WalletSettings::class)
            ->callAction('uploadCertificate', ['file' => $this->upload($certificate, 'pass.cer')])
            ->assertHasNoActionErrors()
            ->assertNotified(__('app.wallet_apple_saved_without_updates'));

        $this->assertTrue(AppleWallet::isConfigured());
    }

    /**
     * @return array<string, array{Closure(string): string, string}>
     */
    public static function certificatesThatCannotWork(): array
    {
        return [
            'another kind of file' => [fn (): string => 'not a certificate', 'wallet_refused_not_certificate'],
            'a certificate for something else' => [
                fn (string $key): string => AppleAuthority::certificateFor($key, type: 'app.t3al.web'), 'wallet_refused_other_kind',
            ],
            'a certificate for a request made elsewhere' => [
                fn (): string => AppleAuthority::certificateFor(AppleAuthority::privateKey()), 'wallet_refused_other_request',
            ],
            'a certificate that apple did not sign' => [
                fn (string $key): string => AppleAuthority::certificateFor($key, signedBy: 'Somebody'), 'wallet_refused_not_from_apple',
            ],
        ];
    }

    /**
     * @param  Closure(string): string  $file
     */
    #[DataProvider('certificatesThatCannotWork')]
    public function test_a_certificate_that_cannot_work_is_refused_with_its_reason(Closure $file, string $reason): void
    {
        Livewire::test(WalletSettings::class)->callAction('downloadRequest');

        Livewire::test(WalletSettings::class)
            ->callAction('uploadCertificate', ['file' => $this->upload($file(SavedWallets::apple()['pending_key']), 'pass.cer')])
            ->assertHasActionErrors(['file' => __('app.'.$reason)]);

        $this->assertFalse(AppleWallet::isConfigured());
    }

    public function test_an_expired_certificate_is_refused(): void
    {
        Livewire::test(WalletSettings::class)->callAction('downloadRequest');
        $certificate = AppleAuthority::certificateFor(SavedWallets::apple()['pending_key'], days: 0);

        Livewire::test(WalletSettings::class)
            ->callAction('uploadCertificate', ['file' => $this->upload($certificate, 'pass.cer')])
            ->assertHasActionErrors(['file' => __('app.wallet_refused_expired')]);

        $this->assertFalse(AppleWallet::isConfigured());
    }

    public function test_a_renewed_certificate_keeps_the_cards_on_phones_connected(): void
    {
        AppleAuthority::install();
        $before = SavedWallets::apple();
        $certificate = $this->certificateFromApple();
        $this->assertTrue(AppleWallet::isConfigured(), 'The old certificate works until the new one arrives.');
        $this->appleAnswers('BadDeviceToken');

        Livewire::test(WalletSettings::class)
            ->callAction('uploadCertificate', ['file' => $this->upload($certificate, 'pass.cer')])
            ->assertHasNoActionErrors();

        $after = SavedWallets::apple();
        $this->assertNotSame($before['certificate'], $after['certificate']);
        $this->assertSame($before['webservice_secret'], $after['webservice_secret']);
    }

    public function test_phones_that_follow_another_identifier_are_forgotten(): void
    {
        AppleAuthority::install();
        $pass = MobilePass::query()->create(['pass_serial' => '1', 'type' => 'storeCard', 'platform' => 'apple', 'builder_name' => 'store_card', 'content' => [], 'images' => []]);
        AppleMobilePassDevice::query()->create(['id' => 'phone', 'push_token' => 'token']);
        $pass->registrations()->create(['device_id' => 'phone', 'pass_type_id' => AppleAuthority::TYPE]);
        Livewire::test(WalletSettings::class)->callAction('downloadRequest');
        $this->appleAnswers('BadDeviceToken');

        Livewire::test(WalletSettings::class)->callAction('uploadCertificate', ['file' => $this->upload(
            AppleAuthority::certificateFor(SavedWallets::apple()['pending_key'], type: 'pass.app.t3al.other'),
            'pass.cer',
        )]);

        $this->assertSame(0, AppleMobilePassRegistration::query()->count());
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function answersFromApple(): array
    {
        return [
            'the certificate is fine' => [400, 'BadDeviceToken', 'wallet_apple_accepts'],
            'the certificate was revoked' => [403, 'BadCertificate', 'wallet_apple_refuses'],
            'apple is down' => [503, 'ServiceUnavailable', 'wallet_busy'],
        ];
    }

    #[DataProvider('answersFromApple')]
    public function test_the_admin_can_ask_apple_whether_updates_will_arrive(int $status, string $reason, string $answer): void
    {
        AppleAuthority::install();
        $this->appleAnswers($reason, $status);

        Livewire::test(WalletSettings::class)
            ->callAction('checkApple')
            ->assertNotified(__('app.'.$answer, ['service' => 'Apple']));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('apns-topic', AppleAuthority::TYPE));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function checks(): array
    {
        return ['Apple' => ['checkApple'], 'Google' => ['checkGoogle']];
    }

    #[DataProvider('checks')]
    public function test_the_check_names_a_site_address_that_phones_cannot_use(string $check): void
    {
        AppleAuthority::install();
        $this->connectGoogle();
        config(['app.url' => 'http://cards.example.com']);

        Livewire::test(WalletSettings::class)
            ->callAction($check)
            ->assertNotified(__('app.wallet_no_https'));
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function certificateAges(): array
    {
        return [
            'a new certificate' => [0, 'apple_wallet', 'good'],
            'a certificate in its last month' => [380, 'apple_certificate', 'warn'],
            'a certificate that ended' => [400, 'apple_certificate', 'bad'],
        ];
    }

    #[DataProvider('certificateAges')]
    public function test_the_system_status_follows_the_certificate(int $daysLater, string $check, string $state): void
    {
        AppleAuthority::install();
        $this->travel($daysLater)->days();

        $found = collect(SystemHealth::checks())->first(fn (array $check): bool => str_starts_with($check['key'], 'apple_'));

        $this->assertSame([$check, $state], [$found['key'], $found['state']]);
        $this->assertSame($state !== 'good', filled($found['detail']), 'It says when the certificate ends.');
    }

    public function test_the_issuer_number_and_the_key_file_connect_google(): void
    {
        Livewire::test(WalletSettings::class)
            ->callAction('connectGoogle', ['issuer_id' => '٣٣٨٨ ٠٠٠٠ ٠٠٠٠ ٠٠٠٠ ٠٠١', 'file' => $this->upload($this->googleKey(), 'key.json')])
            ->assertHasNoActionErrors()
            ->assertSee(self::SERVICE_EMAIL);

        $this->assertTrue(GoogleWallet::isConfigured());
        $this->assertFalse(GoogleWallet::isOffered(), 'Google first has to allow the account to give cards to everybody.');
        $this->assertSame(self::ISSUER, config('mobile-pass.google.issuer_id'));
        $this->assertNoUploadIsLeft();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function filesThatAreNotAGoogleKey(): array
    {
        return [
            'not json' => ['hello'],
            'a key for signing people in' => ['{"web":{"client_id":"1","client_secret":"2"}}'],
            'a service account without a usable key' => ['{"type":"service_account","client_email":"cards@shop-cards.iam.gserviceaccount.com","private_key":"broken"}'],
        ];
    }

    #[DataProvider('filesThatAreNotAGoogleKey')]
    public function test_a_file_that_is_not_a_google_key_is_refused(string $contents): void
    {
        Livewire::test(WalletSettings::class)
            ->callAction('connectGoogle', ['issuer_id' => self::ISSUER, 'file' => $this->upload($contents, 'key.json')])
            ->assertHasActionErrors(['file' => __('app.wallet_refused_not_google_key')]);

        $this->assertFalse(GoogleWallet::isConfigured());
        $this->assertNoUploadIsLeft();
    }

    public function test_the_issuer_number_can_be_corrected_without_the_key_file(): void
    {
        $this->connectGoogle();
        $program = LoyaltyProgram::factory()->create(['google_class_synced_at' => now()]);
        $pass = MobilePass::query()->create(['pass_serial' => self::ISSUER.'.card', 'type' => 'storeCard', 'platform' => 'google', 'builder_name' => 'loyalty', 'content' => [], 'images' => []]);

        Livewire::test(WalletSettings::class)
            ->callAction('connectGoogle', ['issuer_id' => '3388000000000000002'])
            ->assertHasNoActionErrors();

        $this->assertSame('3388000000000000002', config('mobile-pass.google.issuer_id'));
        $this->assertSame(self::SERVICE_EMAIL, GoogleWallet::serviceEmail());
        $this->assertNotNull($pass->refresh()->expired_at, 'A card that belongs to the old account cannot be reached any more.');
        $this->assertNull($program->refresh()->google_class_synced_at);
    }

    public function test_a_new_key_is_used_at_once(): void
    {
        $this->connectGoogle();

        GoogleWallet::connect(self::ISSUER, $this->googleKey(['client_email' => 'new@shop-cards.iam.gserviceaccount.com']));

        $this->assertNull(cache()->get('mobile-pass.google.access-token'));
        $this->assertSame('new@shop-cards.iam.gserviceaccount.com', GoogleWallet::serviceEmail());
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function newGoogleDetails(): array
    {
        return [
            'another issuer number' => ['3388000000000000002', self::SERVICE_EMAIL, false],
            'another service account' => [self::ISSUER, 'new@shop-cards.iam.gserviceaccount.com', false],
            'a new key of the same account' => [self::ISSUER, self::SERVICE_EMAIL, true],
        ];
    }

    #[DataProvider('newGoogleDetails')]
    public function test_customers_do_not_see_the_button_of_an_account_that_was_not_checked(string $issuer, string $email, bool $isOffered): void
    {
        $this->connectGoogle();
        SavedWallets::saveGoogle(['connected_at' => now()->getTimestamp(), 'offered' => true]);

        Livewire::test(WalletSettings::class)
            ->callAction('connectGoogle', ['issuer_id' => $issuer, 'file' => $this->upload($this->googleKey(['client_email' => $email]), 'key.json')])
            ->assertHasNoActionErrors();

        $this->assertSame($isOffered, GoogleWallet::isOffered());
        $this->assertSame($isOffered, filled(SavedWallets::google()['connected_at']), 'The step "check the connection" is open again.');
    }

    /**
     * @return array<string, array{array<string, array{int, array<string, mixed>}>, string}>
     */
    public static function answersFromGoogle(): array
    {
        $token = ['oauth2.googleapis.com/token' => [200, ['access_token' => 'token', 'expires_in' => 3600]]];

        return [
            'everything works' => [$token + ['walletobjects.googleapis.com/*' => [200, ['resources' => []]]], 'wallet_google_accepts'],
            'the key was deleted' => [['oauth2.googleapis.com/token' => [400, ['error' => 'invalid_grant']]], 'wallet_google_wrong_key'],
            'the service is off' => [
                $token + ['walletobjects.googleapis.com/*' => [403, ['error' => ['message' => 'Google Wallet API has not been used in project 1 before or it is disabled.', 'details' => [['reason' => 'SERVICE_DISABLED']]]]]],
                'wallet_google_service_off',
            ],
            'the service account was not invited' => [$token + ['walletobjects.googleapis.com/*' => [403, ['error' => ['message' => 'Permission denied.']]]], 'wallet_google_no_access'],
            'google is down' => [$token + ['walletobjects.googleapis.com/*' => [503, ['error' => ['message' => 'The service is currently unavailable.']]]], 'wallet_busy'],
            'the sign-in of google is down' => [['oauth2.googleapis.com/token' => [500, []]], 'wallet_busy'],
        ];
    }

    /**
     * @param  array<string, array{int, array<string, mixed>}>  $answers
     */
    #[DataProvider('answersFromGoogle')]
    public function test_the_admin_is_told_what_google_still_needs(array $answers, string $message): void
    {
        $this->connectGoogle();
        Http::fake(array_map(fn (array $answer) => Http::response($answer[1], $answer[0]), $answers));

        Livewire::test(WalletSettings::class)
            ->callAction('checkGoogle')
            ->assertNotified(__('app.'.$message, ['service' => 'Google']));
    }

    public function test_the_admin_decides_when_customers_see_the_button(): void
    {
        $this->connectGoogle();

        Livewire::test(WalletSettings::class)->call('offer', 'google', true);
        $this->assertTrue(GoogleWallet::isOffered());

        Livewire::test(WalletSettings::class)->call('offer', 'google', false);
        $this->assertFalse(GoogleWallet::isOffered());
        $this->assertTrue(GoogleWallet::isConfigured(), 'Cards that are already on phones keep getting their stamps.');
    }

    public function test_the_keys_never_reach_the_browser(): void
    {
        AppleAuthority::install();
        $this->connectGoogle();
        $saved = SavedWallets::apple();

        $page = $this->get(WalletSettings::getUrl(panel: 'admin'))->assertOk()->getContent();

        foreach ([$saved['certificate'], $saved['certificate_password'], $saved['webservice_secret'], 'PRIVATE KEY'] as $secret) {
            $this->assertStringNotContainsString($secret, $page);
        }
    }

    public function test_the_saved_accounts_are_in_use_from_the_start_of_every_visit(): void
    {
        AppleAuthority::install();
        $this->connectGoogle();
        config(['mobile-pass.apple.certificate' => null, 'mobile-pass.google.issuer_id' => null]);

        (new AppServiceProvider($this->app))->boot();

        $this->assertTrue(AppleWallet::isConfigured());
        $this->assertTrue(GoogleWallet::isConfigured());
    }

    public function test_accounts_from_the_servers_settings_file_still_work(): void
    {
        config(['mobile-pass.google.issuer_id' => self::ISSUER, 'mobile-pass.google.service_account_key' => $this->googleKey()]);

        SavedWallets::apply();

        $this->assertSame([], AppSetting::read(AppSetting::GOOGLE_WALLET));
        $this->assertTrue(GoogleWallet::isOffered());
    }

    public function test_the_issuer_number_from_the_servers_settings_file_can_be_corrected_here(): void
    {
        config(['mobile-pass.google.issuer_id' => self::ISSUER, 'mobile-pass.google.service_account_key' => $this->googleKey()]);

        Livewire::test(WalletSettings::class)
            ->callAction('connectGoogle', ['issuer_id' => '3388000000000000002'])
            ->assertHasNoActionErrors();

        $this->assertSame('3388000000000000002', config('mobile-pass.google.issuer_id'));
        $this->assertSame(self::SERVICE_EMAIL, GoogleWallet::serviceEmail());
    }
}
