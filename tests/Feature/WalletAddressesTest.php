<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The addresses that Apple and Google call to keep the cards in their wallets up to date.
 */
class WalletAddressesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function addresses(): array
    {
        return [
            'a phone adds a card' => ['POST', '/passkit/v1/devices/phone/registrations/pass.app.t3al/1'],
            'a phone removes a card' => ['DELETE', '/passkit/v1/devices/phone/registrations/pass.app.t3al/1'],
            'a phone asks for the card' => ['GET', '/passkit/v1/passes/pass.app.t3al/1'],
            'a phone asks what changed' => ['GET', '/passkit/v1/devices/phone/registrations/pass.app.t3al'],
            'a phone reports a problem' => ['POST', '/passkit/v1/log'],
            'google reports a saved card' => ['POST', '/passkit/v1/google/callbacks'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_the_addresses_do_not_exist_while_no_wallet_is_set_up(string $method, string $address): void
    {
        // Without a secret, an empty one would open these addresses to anybody.
        $this->withHeader('Authorization', 'ApplePass ')->call($method, $address)->assertNotFound();
    }

    public function test_a_caller_without_the_right_key_is_refused(): void
    {
        config([
            'mobile-pass.apple.type_identifier' => 'pass.app.t3al',
            'mobile-pass.apple.team_identifier' => 'TEAM123',
            'mobile-pass.apple.certificate_path' => '/path/to/certificate.p12',
            'mobile-pass.apple.webservice.secret' => 'a-secret-only-apple-gets',
            'mobile-pass.google.issuer_id' => '3388000000000000001',
            'mobile-pass.google.service_account_key' => '{}',
        ]);

        $this->withHeader('Authorization', 'ApplePass guess')->get('/passkit/v1/passes/pass.app.t3al/1')->assertUnauthorized();
        $this->post('/passkit/v1/google/callbacks')->assertUnauthorized();
    }

    public function test_one_address_cannot_be_called_without_end(): void
    {
        foreach (range(1, 60) as $visit) {
            $this->post('/passkit/v1/log');
        }

        $this->post('/passkit/v1/log')->assertTooManyRequests();
    }
}
