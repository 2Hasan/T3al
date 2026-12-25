<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Actions\DeleteCustomer;
use App\Actions\IssueLoyaltyCard;
use App\Actions\RedeemReward;
use App\Actions\RenewCardLink;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\User;
use App\Support\CardPicture;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Enums\Platform;
use Tests\TestCase;

class GoogleWalletTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER_ID = '3388000000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        $privateKey = '';
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $privateKey);

        config([
            'app.url' => 'https://cards.example.com',
            'mobile-pass.google.issuer_id' => self::ISSUER_ID,
            'mobile-pass.google.service_account_key' => json_encode([
                'type' => 'service_account',
                'client_email' => 'wallet@test-project.iam.gserviceaccount.com',
                'private_key' => $privateKey,
            ]),
        ]);

        cache()->put('mobile-pass.google.access-token', 'test-token', 3600);
        $this->withoutDefer();
        Http::preventStrayRequests();
        Http::fake(['walletobjects.googleapis.com/*' => Http::response(['id' => 'ok'])]);
    }

    /**
     * The first fake that matches an address answers, so a new client is needed to change the answer.
     */
    private function googleAnswers(PromiseInterface $answer): void
    {
        Http::swap(new HttpClient);
        Http::preventStrayRequests();
        Http::fake(['walletobjects.googleapis.com/*' => $answer]);
    }

    private function googleIsDown(): void
    {
        $this->googleAnswers(Http::response(['error' => 'down'], 500));
    }

    private function googleWorks(): void
    {
        $this->googleAnswers(Http::response(['id' => 'ok']));
    }

    public function test_the_card_page_shows_the_google_button_only_when_google_is_configured(): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->get(route('cards.show', $card))->assertSee(route('cards.google', $card));

        config(['mobile-pass.google.issuer_id' => null]);

        $this->get(route('cards.show', $card))->assertDontSee(route('cards.google', $card));
        $this->get(route('cards.google', $card))->assertNotFound();
    }

    public function test_adding_to_google_wallet_creates_the_program_class_and_the_customers_pass(): void
    {
        $program = LoyaltyProgram::factory()->create(['name' => 'بطاقة القهوة', 'background_color' => '#3B2416']);
        $card = LoyaltyCard::factory()->for($program, 'loyaltyProgram')->withStamps(3)->create(['merchant_id' => $program->merchant_id]);

        $this->get(route('cards.google', $card))
            ->assertRedirectContains('https://pay.google.com/gp/v/save/');

        $classId = self::ISSUER_ID.'.testing-program-'.$program->id;
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/loyaltyClass')
            && $request['id'] === $classId
            && $request['programName'] === 'بطاقة القهوة'
            && $request['programLogo']['sourceUri']['uri'] === CardPicture::logoUrl($program)
            && $request['hexBackgroundColor'] === '#3B2416');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/loyaltyObject')
            && $request['classId'] === $classId
            && $request['accountId'] === $card->code
            && $request['loyaltyPoints']['balance']['string'] === '3/10'
            && $request['heroImage']['sourceUri']['uri'] === CardPicture::stampsUrl($card)
            && $request['barcode']['value'] === $card->code);

        $this->assertNotNull($card->firstGooglePass());
        $this->assertNotNull($program->refresh()->google_class_synced_at);
    }

    public function test_opening_the_google_link_twice_reuses_the_same_pass(): void
    {
        $card = LoyaltyCard::factory()->create();

        $this->get(route('cards.google', $card));
        $this->get(route('cards.google', $card));

        $this->assertCount(1, $card->googlePasses);
        Http::assertSentCount(2);
    }

    public function test_stamping_updates_the_google_card_and_then_notifies_the_customer(): void
    {
        $card = app(IssueLoyaltyCard::class)->handle(LoyaltyProgram::factory()->create(['stamps_required' => 10]), 'Ali', '36000001');
        $this->get(route('cards.google', $card));

        app(AddStamp::class)->handle($card, User::factory()->create());

        [$update, $notice] = $this->sentAfterAdding();
        $this->assertSame('PATCH', $update->method());
        $this->assertSame('1/10', $update['loyaltyPoints']['balance']['string']);
        $this->assertSame('0', $update['secondaryLoyaltyPoints']['balance']['string']);
        $this->assertStringEndsWith("-card-{$card->code}/addMessage", $notice->url());
        $this->assertSame('TEXT_AND_NOTIFY', $notice['message']['messageType']);
        $this->assertSame('أختامك الآن: 1/10', $notice['message']['header']);
        $this->assertSame('بقيت 9 أختام على المكافأة', $notice['message']['body']);
        $this->assertSame([['language' => 'en', 'value' => 'Your stamps now: 1/10']], $notice['message']['localizedHeader']['translatedValues']);
    }

    public function test_a_full_card_tells_the_customer_about_the_reward(): void
    {
        $program = LoyaltyProgram::factory()->create(['stamps_required' => 10, 'reward_label' => 'قهوة مجانية']);
        $card = LoyaltyCard::factory()->for($program, 'loyaltyProgram')->withStamps(9)->create(['merchant_id' => $program->merchant_id]);
        $this->get(route('cards.google', $card));

        app(AddStamp::class)->handle($card, User::factory()->create());

        $notice = $this->sentAfterAdding()[1];
        $this->assertSame('مكافأة جاهزة للاستلام', $notice['message']['header']);
        $this->assertSame('اطلبها من الكاشير: قهوة مجانية', $notice['message']['body']);
    }

    /**
     * Google allows three notices a day for each card and refuses the rest.
     */
    public function test_the_stamp_still_reaches_the_card_when_google_refuses_another_notice(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->get(route('cards.google', $card));
        Exceptions::fake();
        Http::swap(new HttpClient);
        Http::fake([
            '*/addMessage' => Http::response(['error' => ['message' => 'QuotaExceededException']], 429),
            'walletobjects.googleapis.com/*' => Http::response(['id' => 'ok']),
        ]);

        app(AddStamp::class)->handle($card, User::factory()->create());

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && ! isset($request['notifyPreference']));
        Exceptions::assertNothingReported();
    }

    public function test_only_good_news_uses_one_of_the_customers_notices(): void
    {
        $owner = User::factory()->create();
        $card = LoyaltyCard::factory()->create(['rewards_available' => 1]);
        $this->get(route('cards.google', $card));
        app(AddStamp::class)->handle($card, $owner);

        app(RedeemReward::class)->handle($card, $owner);
        $card->customer->update(['name' => 'Sara']);
        $card->loyaltyProgram->update(['reward_label' => 'كرك مجاني']);
        app(AddStamp::class)->handle($card, $owner);
        app(RenewCardLink::class)->handle($card->refresh());

        $this->assertCount(2, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/addMessage')));
    }

    /**
     * What Google was sent after the card itself was added.
     *
     * @return list<Request>
     */
    private function sentAfterAdding(): array
    {
        return Http::recorded()->map(fn (array $pair): Request => $pair[0])->slice(2)->values()->all();
    }

    public function test_the_words_on_the_card_come_in_both_languages(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get(route('cards.google', LoyaltyCard::factory()->create()));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/loyaltyObject')
            && $request['loyaltyPoints']['label'] === 'الأختام'
            && $request['loyaltyPoints']['localizedLabel']['translatedValues'] === [['language' => 'en', 'value' => 'Stamps']]
            && $request['textModulesData'][0]['header'] === 'المكافأة');
    }

    public function test_a_new_design_reaches_google_at_once(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->get(route('cards.google', $card));

        $card->loyaltyProgram->update(['name' => 'بطاقة جديدة']);
        $card->merchant->update(['name' => 'مقهى البحر']);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/loyaltyClass')
            && $request['programName'] === 'بطاقة جديدة');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/loyaltyClass')
            && $request['issuerName'] === 'مقهى البحر');
    }

    public function test_a_design_that_did_not_reach_google_goes_with_the_next_stamp(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->get(route('cards.google', $card));
        Exceptions::fake();
        $this->googleIsDown();
        $card->loyaltyProgram->update(['name' => 'بطاقة جديدة']);
        $this->googleWorks();

        app(AddStamp::class)->handle($card, User::factory()->create());

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/loyaltyClass')
            && $request['programName'] === 'بطاقة جديدة');
    }

    public function test_the_design_is_not_sent_again_with_every_stamp(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->get(route('cards.google', $card));

        app(AddStamp::class)->handle($card, User::factory()->create());
        app(AddStamp::class)->handle($card, User::factory()->create());

        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/loyaltyClass')));
    }

    public function test_a_google_outage_brings_the_customer_back_with_a_message(): void
    {
        $card = LoyaltyCard::factory()->create();
        Exceptions::fake();
        $this->googleIsDown();

        $this->get(route('cards.google', $card))->assertRedirect(route('cards.show', $card).'#wallet');

        $this->get(route('cards.show', $card))->assertSeeInOrder(['id="wallet"', __('app.wallet_add_failed')], false);
        Exceptions::assertReportedCount(1);
    }

    public function test_a_google_outage_does_not_undo_a_stamp(): void
    {
        $card = app(IssueLoyaltyCard::class)->handle(LoyaltyProgram::factory()->create(), 'Ali', '36000003');
        $this->get(route('cards.google', $card));
        Exceptions::fake();
        $this->googleIsDown();

        $card = app(AddStamp::class)->handle($card, User::factory()->create());

        $this->assertSame(1, $card->refresh()->stamps);
        Exceptions::assertReportedCount(1);
    }

    public function test_a_renewed_link_expires_the_old_wallet_cards_and_new_ones_carry_the_new_code(): void
    {
        $card = app(IssueLoyaltyCard::class)->handle(LoyaltyProgram::factory()->create(), 'Ali', '36000005');
        $this->get(route('cards.google', $card));
        $oldCode = $card->code;

        app(RenewCardLink::class)->handle($card);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && str_contains($request->url(), "-card-{$oldCode}")
            && $request['state'] === 'EXPIRED');
        $this->assertNotSame($oldCode, $card->code);
        $this->assertNull($card->walletPass(Platform::Google));

        $this->get(route('cards.google', $card))->assertRedirectContains('https://pay.google.com/gp/v/save/');

        $this->assertSame($card->code, $card->walletPass(Platform::Google)->content['googleObjectPayload']['barcode']['value']);
    }

    public function test_a_google_outage_does_not_keep_the_old_code_working(): void
    {
        $card = app(IssueLoyaltyCard::class)->handle(LoyaltyProgram::factory()->create(), 'Ali', '36000006');
        $this->get(route('cards.google', $card));
        $oldCode = $card->code;
        Exceptions::fake();
        $this->googleIsDown();

        app(RenewCardLink::class)->handle($card);

        Exceptions::assertReportedCount(1);
        $this->assertNull($card->walletPass(Platform::Google));
        $this->get(route('cards.show', $oldCode))->assertNotFound();
    }

    public function test_deleting_a_customer_empties_the_card_that_google_keeps(): void
    {
        $card = app(IssueLoyaltyCard::class)->handle(LoyaltyProgram::factory()->create(), 'Ali', '36000007');
        $this->get(route('cards.google', $card));

        app(DeleteCustomer::class)->handle($card->customer);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), "-card-{$card->code}")
            && $request['state'] === 'EXPIRED'
            && $request['accountName'] === null
            && $request['loyaltyPoints'] === null
            && $request['linksModuleData'] === null);
    }

    public function test_a_slow_google_does_not_keep_a_customer_waiting_for_long(): void
    {
        $waits = [];
        Http::fake(function (Request $request, array $options) use (&$waits) {
            $waits[] = $options['timeout'];

            return Http::response(['access_token' => 'token']);
        });
        cache()->forget('mobile-pass.google.access-token');

        $this->get(route('cards.google', LoyaltyCard::factory()->create()));

        $this->assertCount(3, $waits, 'Google is asked for a token, the design and the card.');
        $this->assertLessThanOrEqual(10, max($waits), 'Seconds, for each request.');
    }

    public function test_a_google_that_does_not_answer_is_not_asked_again_while_the_customer_waits(): void
    {
        $card = LoyaltyCard::factory()->create();
        Exceptions::fake();
        $asked = 0;
        Http::swap(new HttpClient);
        Http::fake(function (Request $request) use (&$asked) {
            $asked++;

            return Http::failedConnection('cURL error 28: Operation timed out after 8002 milliseconds with 0 bytes received');
        });

        $this->get(route('cards.google', $card))->assertRedirect(route('cards.show', $card).'#wallet');

        $this->assertSame(1, $asked);
        Exceptions::assertReportedCount(1);
    }

    public function test_cards_issued_without_google_never_call_the_google_api(): void
    {
        $card = app(IssueLoyaltyCard::class)->handle(LoyaltyProgram::factory()->create(), 'Ali', '36000004');

        app(AddStamp::class)->handle($card, User::factory()->create());

        Http::assertNothingSent();
    }
}
