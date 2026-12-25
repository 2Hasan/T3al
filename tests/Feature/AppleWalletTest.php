<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Actions\MarkOrderReady;
use App\Actions\RedeemReward;
use App\Actions\RenewCardLink;
use App\Actions\ReverseCardActivity;
use App\Actions\SyncAppleWalletPass;
use App\Enums\OrderNotice;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassDevice;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Tests\AppleAuthority;
use Tests\TestCase;
use ZipArchive;

/**
 * The customer's card inside Apple Wallet: how it is made, signed and kept up to date.
 */
class AppleWalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://cards.example.com']);
        AppleAuthority::install();
        $this->withoutDefer();
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $design
     */
    private function cardWith(int $stamps = 3, array $design = []): LoyaltyCard
    {
        $program = LoyaltyProgram::factory()
            ->for(Merchant::factory()->create(['name' => 'مقهى السيف']))
            ->create(['stamps_required' => 10, 'reward_label' => 'قهوة مجانية', ...$design]);

        return LoyaltyCard::factory()->for($program, 'loyaltyProgram')->withStamps($stamps)->create(['merchant_id' => $program->merchant_id]);
    }

    /**
     * Adds the card the way an iPhone does, and opens the file it gets.
     */
    private function addToPhone(LoyaltyCard $card): ZipArchive
    {
        return $this->open($this->get(route('cards.apple', $card))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.apple.pkpass')
            ->getContent());
    }

    private function open(string $file): ZipArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'pass');
        file_put_contents($path, $file);
        $zip = new ZipArchive;
        $zip->open($path);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $zip;
    }

    /**
     * @return array<string, mixed>
     */
    private function contentOf(ZipArchive $pass): array
    {
        return json_decode($pass->getFromName('pass.json'), true);
    }

    /**
     * What the front and the back of the card say, by field.
     *
     * @return array<string, string>
     */
    private function fieldsOf(ZipArchive $pass): array
    {
        return collect($this->contentOf($pass)['storeCard'])->flatten(1)->pluck('value', 'key')->all();
    }

    /**
     * Tells the site that this phone follows the card, as Wallet does right after adding it.
     */
    private function follow(MobilePass $pass, string $phone): void
    {
        $this->withHeader('Authorization', 'ApplePass '.config('mobile-pass.apple.webservice.secret'))
            ->postJson("/passkit/v1/devices/{$phone}/registrations/".AppleAuthority::TYPE."/{$pass->pass_serial}", ['pushToken' => "token-of-{$phone}"])
            ->assertCreated();
    }

    public function test_the_card_is_made_when_the_customer_asks_for_it(): void
    {
        $card = $this->cardWith(stamps: 3);
        $this->assertCount(0, $card->mobilePasses);

        $pass = $this->addToPhone($card);

        $content = $this->contentOf($pass);
        $this->assertSame('3/10', $this->fieldsOf($pass)['stamps']);
        $this->assertSame('قهوة مجانية', $this->fieldsOf($pass)['reward']);
        $this->assertSame('مقهى السيف', $content['logoText']);
        $this->assertSame($card->code, $content['barcodes'][0]['message']);
        $this->assertSame('https://cards.example.com/passkit', $content['webServiceURL']);
    }

    public function test_adding_the_card_again_gives_the_same_card(): void
    {
        $card = $this->cardWith();

        $first = $this->contentOf($this->addToPhone($card));
        $second = $this->contentOf($this->addToPhone($card));

        $this->assertSame($first['serialNumber'], $second['serialNumber']);
        $this->assertSame(1, $card->mobilePasses()->count());
    }

    public function test_the_card_is_signed_with_the_certificate_and_names_who_issued_it(): void
    {
        $pass = $this->addToPhone($this->cardWith());
        $files = array_map(fn (string $name): string => tempnam(sys_get_temp_dir(), $name), ['manifest', 'signature', 'signers']);
        [$manifest, $signature, $signers] = $files;
        file_put_contents($manifest, $pass->getFromName('manifest.json'));
        file_put_contents($signature, "-----BEGIN PKCS7-----\n".chunk_split(base64_encode($pass->getFromName('signature')), 64, "\n").'-----END PKCS7-----');

        $isGenuine = openssl_cms_verify($manifest, OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, $signers, [config('services.apple_wallet.authority_path')], null, null, null, $signature, OPENSSL_ENCODING_PEM);
        $signer = openssl_x509_parse(file_get_contents($signers))['subject']['UID'];
        array_map(unlink(...), $files);

        $this->assertTrue($isGenuine, (string) openssl_error_string());
        $this->assertSame(AppleAuthority::TYPE, $signer);
        foreach (json_decode($pass->getFromName('manifest.json'), true) as $file => $hash) {
            $this->assertSame($hash, sha1($pass->getFromName($file)), "{$file} is not what was signed.");
        }
    }

    public function test_the_card_shows_its_stamps_as_a_picture(): void
    {
        $pass = $this->addToPhone($this->cardWith());

        foreach (['icon.png' => [29, 29], 'logo@2x.png' => [100, 100], 'ar.lproj/strip@2x.png' => [750, 288], 'en.lproj/strip@3x.png' => [1125, 432]] as $file => $size) {
            $this->assertSame($size, array_slice(getimagesizefromstring((string) $pass->getFromName($file)) ?: [], 0, 2), $file);
        }
        $this->assertNotSame($pass->getFromName('ar.lproj/strip.png'), $pass->getFromName('en.lproj/strip.png'), 'The stamps start from the same side in both languages.');
    }

    public function test_the_words_follow_the_language_of_the_phone(): void
    {
        $this->withUnencryptedCookie('locale', 'en');

        $pass = $this->addToPhone($this->cardWith());

        $stamps = $this->contentOf($pass)['storeCard']['headerFields'][0];
        // Apple reads words that are not English only when they are saved this way.
        $english = mb_convert_encoding($pass->getFromName('en.lproj/pass.strings'), 'UTF-8', 'UTF-16');
        $arabic = mb_convert_encoding($pass->getFromName('ar.lproj/pass.strings'), 'UTF-8', 'UTF-16');
        $this->assertSame('الأختام', $stamps['label']);
        $this->assertSame('أختامك الآن: %@', $stamps['changeMessage']);
        $this->assertStringContainsString('"الأختام" = "Stamps";', $english);
        $this->assertStringContainsString('"أختامك الآن: %@" = "Your stamps now: %@";', $english);
        $this->assertStringContainsString('"الأختام" = "الأختام";', $arabic);
    }

    public function test_colours_that_cannot_be_read_are_replaced(): void
    {
        $pass = $this->addToPhone($this->cardWith(design: ['background_color' => '#FFFFFF', 'foreground_color' => '#FFFFE0', 'label_color' => '#FFFFF0']));

        $content = $this->contentOf($pass);
        $this->assertSame('rgb(255, 255, 255)', $content['backgroundColor']);
        $this->assertNotSame('rgb(255, 255, 224)', $content['foregroundColor']);
        $this->assertNotSame('rgb(255, 255, 240)', $content['labelColor']);
    }

    public function test_a_stamp_for_a_customer_without_a_wallet_card_makes_none(): void
    {
        $card = $this->cardWith();

        app(AddStamp::class)->handle($card, User::factory()->create());

        $this->assertSame(0, MobilePass::query()->count());
    }

    public function test_a_ready_order_shows_a_notice_from_the_card_on_the_phone(): void
    {
        $card = $this->cardWith();
        $this->assertSame('—', $this->fieldsOf($this->addToPhone($card))['order']);
        $this->follow($card->walletPass(Platform::Apple), 'iphone');
        Http::fake(['api.push.apple.com/*' => Http::response()]);
        $order = Order::factory()->create(['merchant_id' => $card->merchant_id, 'loyalty_card_id' => $card->id, 'number' => 55]);

        $notice = app(MarkOrderReady::class)->handle($order);

        $this->assertSame(OrderNotice::Phone, $notice);
        Http::assertSentCount(1);
        $field = collect($this->contentOf($this->addToPhone($card))['storeCard']['backFields'])->firstWhere('key', 'order');
        $this->assertSame('55', $field['value']);
        $this->assertSame('طلبك رقم %@ جاهز للاستلام', $field['changeMessage']);

        $order->markCollected();

        $field = collect($this->contentOf($this->addToPhone($card))['storeCard']['backFields'])->firstWhere('key', 'order');
        $this->assertSame('—', $field['value']);
        $this->assertArrayNotHasKey('changeMessage', $field, 'A collected order must not ring again.');
    }

    public function test_a_card_that_is_on_no_iphone_does_not_count_as_told(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);
        $order = Order::factory()->create(['merchant_id' => $card->merchant_id, 'loyalty_card_id' => $card->id]);

        $this->assertSame(OrderNotice::None, app(MarkOrderReady::class)->handle($order));
    }

    public function test_a_stamp_reaches_the_card_on_the_phone(): void
    {
        $card = $this->cardWith(stamps: 3);
        $this->addToPhone($card);
        $this->follow($card->walletPass(Platform::Apple), 'iphone');
        Http::fake(['api.push.apple.com/*' => Http::response()]);
        $this->travel(1)->minute();

        app(AddStamp::class)->handle($card, User::factory()->create());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.push.apple.com/3/device/token-of-iphone'
            && $request->hasHeader('apns-topic', AppleAuthority::TYPE));
        $changed = $this->getJson('/passkit/v1/devices/iphone/registrations/'.AppleAuthority::TYPE)->assertOk()->json('serialNumbers');
        $this->assertSame([$card->walletPass(Platform::Apple)->pass_serial], $changed);

        $fetched = $this->withHeader('Authorization', 'ApplePass '.config('mobile-pass.apple.webservice.secret'))
            ->get('/passkit/v1/passes/'.AppleAuthority::TYPE.'/'.$changed[0])
            ->assertOk();
        $this->assertSame('4/10', $this->fieldsOf($this->open($fetched->getContent()))['stamps']);
    }

    public function test_rewards_and_corrections_reach_the_phone_too(): void
    {
        $card = $this->cardWith(stamps: 9);
        $staff = User::factory()->create();
        $this->addToPhone($card);
        $onPhone = fn (): array => array_intersect_key($this->fieldsOf($this->open($card->walletPass(Platform::Apple)->generate())), ['stamps' => 1, 'rewards' => 1]);

        app(AddStamp::class)->handle($card, $staff);
        $this->assertSame(['stamps' => '0/10', 'rewards' => '1'], $onPhone());

        app(RedeemReward::class)->handle($card, $staff);
        $this->assertSame(['stamps' => '0/10', 'rewards' => '0'], $onPhone());

        app(ReverseCardActivity::class)->handle($card->activities()->latest('id')->first(), $staff);
        $this->assertSame(['stamps' => '0/10', 'rewards' => '1'], $onPhone());
    }

    public function test_one_phone_that_cannot_be_reached_does_not_stop_the_others(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);
        $pass = $card->walletPass(Platform::Apple);
        $this->follow($pass, 'broken');
        $this->follow($pass, 'working');
        Exceptions::fake();
        Http::fake(['*/token-of-broken' => Http::response(['reason' => 'InternalServerError'], 500), '*/token-of-working' => Http::response()]);

        app(AddStamp::class)->handle($card, User::factory()->create());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'token-of-working'));
        Exceptions::assertReportedCount(1);
    }

    public function test_a_phone_that_no_longer_has_the_card_is_forgotten(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);
        $pass = $card->walletPass(Platform::Apple);
        $this->follow($pass, 'sold');
        $this->follow($pass, 'reset');
        Http::fake(['*/token-of-sold' => Http::response(['reason' => 'Unregistered'], 410), '*/token-of-reset' => Http::response(['reason' => 'BadDeviceToken'], 400)]);

        app(AddStamp::class)->handle($card, User::factory()->create());

        $this->assertSame(0, $pass->registrations()->count());
        $this->assertSame(2, AppleMobilePassDevice::query()->count());
    }

    public function test_a_renewed_link_cancels_the_card_on_the_old_phone(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);
        $oldPass = $card->walletPass(Platform::Apple);
        $this->follow($oldPass, 'lost');
        Http::fake(['api.push.apple.com/*' => Http::response()]);

        app(RenewCardLink::class)->handle($card);

        Http::assertSentCount(1);
        $cancelled = $this->contentOf($this->open($oldPass->refresh()->generate()));
        $this->assertTrue($cancelled['voided'] ?? false, 'The old phone still shows a card that looks valid.');
        $this->assertSame($card->code, $this->contentOf($this->addToPhone($card))['barcodes'][0]['message']);
    }

    public function test_a_new_design_reaches_the_cards_that_are_already_on_phones(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);
        $this->follow($card->walletPass(Platform::Apple), 'iphone');
        Http::fake(['api.push.apple.com/*' => Http::response()]);

        $card->loyaltyProgram->update(['reward_label' => 'كعكة مجانية']);

        Http::assertSentCount(1);
        $this->assertSame('كعكة مجانية', $this->fieldsOf($this->open($card->walletPass(Platform::Apple)->generate()))['reward']);
    }

    public function test_a_change_that_phones_do_not_show_is_not_sent(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);
        $this->follow($card->walletPass(Platform::Apple), 'iphone');

        $card->loyaltyProgram->update(['is_active' => false]);
        $card->merchant->update(['timezone' => 'Asia/Riyadh']);

        Http::assertNothingSent();
    }

    public function test_the_shop_name_reaches_the_cards_too(): void
    {
        $card = $this->cardWith();
        $this->addToPhone($card);

        $card->merchant->update(['name' => 'مقهى البحر']);

        $this->assertSame('مقهى البحر', $card->walletPass(Platform::Apple)->content['logoText']);
    }

    public function test_a_card_that_cannot_be_made_brings_the_customer_back_with_a_message(): void
    {
        config(['mobile-pass.apple.certificate_password' => 'wrong']);
        cache()->flush();
        Exceptions::fake();
        $card = $this->cardWith();

        $this->get(route('cards.apple', $card))->assertRedirect(route('cards.show', $card).'#wallet');

        $this->get(route('cards.show', $card))->assertSee(__('app.wallet_add_failed'));
        Exceptions::assertReportedCount(1);
    }

    public function test_a_corrected_name_reaches_the_phone(): void
    {
        Http::fake(['api.push.apple.com/*' => Http::response()]);
        $card = $this->cardWith();
        $this->addToPhone($card);
        $pass = $card->walletPass(Platform::Apple);
        $this->follow($pass, 'phone-1');

        $card->customer->update(['name' => 'مريم أحمد']);

        Http::assertSentCount(1);
        $this->assertSame('مريم أحمد', $this->fieldsOf($this->open($pass->refresh()->generate()))['name']);
    }

    public function test_a_busy_shop_sees_its_new_design_on_every_card(): void
    {
        $program = $this->cardWith()->loyaltyProgram;
        LoyaltyCard::factory()->count(59)->for($program, 'loyaltyProgram')->create(['merchant_id' => $program->merchant_id]);
        $program->loyaltyCards->each(fn (LoyaltyCard $card) => app(SyncAppleWalletPass::class)->create($card));

        $program->update(['reward_label' => 'كرك مجاني']);

        $rewards = MobilePass::all()->countBy(fn (MobilePass $pass): string => collect($pass->content['storeCard']['secondaryFields'])->firstWhere('key', 'reward')['value']);
        $this->assertSame(['كرك مجاني' => 60], $rewards->all());
    }
}
