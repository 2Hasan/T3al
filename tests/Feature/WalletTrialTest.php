<?php

namespace Tests\Feature;

use App\Models\LoyaltyCard;
use App\Support\WalletSettings;
use App\Support\WalletTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Tests\AppleAuthority;
use Tests\TestCase;
use ZipArchive;

/**
 * The sample card that the administrator adds to a phone before customers see the button.
 */
class WalletTrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://cards.example.com']);
        Http::preventStrayRequests();
    }

    private function connectGoogle(): void
    {
        WalletSettings::saveGoogle([
            'issuer_id' => '3388000000000000001',
            'service_account_key' => json_encode(['type' => 'service_account', 'client_email' => 'wallet@example.com', 'private_key' => AppleAuthority::privateKey()]),
            'offered' => false,
        ]);
        cache()->put('mobile-pass.google.access-token', 'test-token', 3600);
        Http::fake(['walletobjects.googleapis.com/*' => Http::response(['id' => 'ok'])]);
    }

    public function test_an_iphone_gets_a_sample_card_that_is_not_kept(): void
    {
        AppleAuthority::install();
        WalletSettings::saveApple(['offered' => false]);

        $file = $this->get(WalletTrial::url('apple'))->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass')->getContent();

        $path = tempnam(sys_get_temp_dir(), 'pass');
        file_put_contents($path, $file);
        $pass = new ZipArchive;
        $pass->open($path);
        $content = json_decode($pass->getFromName('pass.json'), true);
        unlink($path);
        $this->assertSame('3/10', $content['storeCard']['headerFields'][0]['value']);
        $this->assertNotFalse($pass->getFromName('signature'));
        // Its phone would ask for updates of a card that does not exist.
        $this->assertArrayNotHasKey('webServiceURL', $content);
        $this->assertSame(0, LoyaltyCard::query()->count() + MobilePass::query()->count());
    }

    public function test_an_android_phone_is_sent_to_google_with_a_sample_card_that_is_not_kept(): void
    {
        $this->connectGoogle();

        $this->get(WalletTrial::url('google'))->assertRedirectContains('https://pay.google.com/gp/v/save/');

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/loyaltyClass')
            && $request['id'] === '3388000000000000001.testing-program-trial');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/loyaltyObject')
            && $request['loyaltyPoints']['balance']['string'] === '3/10');
        $this->assertSame(0, LoyaltyCard::query()->count() + MobilePass::query()->count());
    }

    public function test_the_address_stops_working_and_cannot_be_guessed(): void
    {
        AppleAuthority::install();
        $address = WalletTrial::url('apple');

        $this->get('/wallet-trial/apple')->assertForbidden();
        $this->travel(WalletTrial::MINUTES + 1)->minutes();

        $this->get($address)->assertForbidden()->assertSee(__('app.error_wallet_trial_text'));
    }

    public function test_a_sample_that_cannot_be_made_says_where_to_look(): void
    {
        AppleAuthority::install();
        config(['mobile-pass.apple.certificate_password' => 'wrong']);
        Exceptions::fake();

        $this->get(WalletTrial::url('apple'))->assertStatus(502)->assertSee(__('app.error_wallet_trial_text'));

        Exceptions::assertReportedCount(1);
    }
}
