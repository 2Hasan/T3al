<?php

namespace Tests\Feature;

use App\Actions\DeleteCustomer;
use App\Actions\SyncAppleWalletPass;
use App\Enums\MerchantRole;
use App\Filament\Pages\ScanCard;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Filament\Resources\LoyaltyCards\Pages\ManageLoyaltyCards;
use App\Filament\Resources\LoyaltyCards\Pages\ViewLoyaltyCard;
use App\Models\CardActivity;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Support\CustomerExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\LaravelMobilePass\Actions\Apple\RegisterDeviceAction;
use Spatie\LaravelMobilePass\Models\Apple\AppleMobilePassDevice;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Tests\TestCase;

class CustomerPageTest extends TestCase
{
    use RefreshDatabase;

    private function cardIn(Merchant $shop, array $customer = [], array $card = []): LoyaltyCard
    {
        $program = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);

        return LoyaltyCard::factory()->create([
            'loyalty_program_id' => $program->id,
            'customer_id' => Customer::factory()->create(['merchant_id' => $shop->id, ...$customer])->id,
            ...$card,
        ]);
    }

    public function test_the_owner_corrects_a_customers_details(): void
    {
        $card = $this->cardIn($this->shopWith());
        $this->actingAsOwnerOf($card->merchant);

        Livewire::test(ViewLoyaltyCard::class, ['record' => $card->code])
            ->callAction('editCustomer', ['name' => 'Maryam Ali', 'phone' => '3999 1234', 'birth_day' => 20, 'birth_month' => 4])
            ->assertHasNoActionErrors()
            ->assertSee('Maryam Ali');

        $customer = $card->customer->refresh();
        $this->assertSame('97339991234', $customer->phone);
        $this->assertSame('04-20', $customer->birthday->format('m-d'));
    }

    public function test_two_customers_of_a_shop_cannot_share_a_phone_number(): void
    {
        $shop = $this->shopWith();
        $this->cardIn($shop, ['phone' => '97339991234']);
        $card = $this->cardIn($shop, ['phone' => '97336000000']);
        $this->actingAsOwnerOf($shop);

        Livewire::test(ViewLoyaltyCard::class, ['record' => $card->code])
            ->callAction('editCustomer', ['name' => 'X', 'phone' => '39991234'])
            ->assertHasActionErrors(['phone' => __('app.phone_taken')]);

        $this->assertSame('97336000000', $card->customer->refresh()->phone);
    }

    public function test_deleting_a_customer_removes_their_data_and_keeps_the_orders(): void
    {
        config(['mobile-pass.apple.certificate_path' => '/path/to/certificate.p12']);
        $card = $this->cardIn($this->shopWith());
        CardActivity::factory()->create(['loyalty_card_id' => $card->id]);
        PushSubscription::factory()->create(['loyalty_card_id' => $card->id]);
        $pass = app(SyncAppleWalletPass::class)->create($card);
        app(RegisterDeviceAction::class)->execute('phone-1', 'push-token', 'pass.app.t3al.test', $pass->pass_serial);
        $order = Order::factory()->create(['merchant_id' => $card->merchant_id, 'loyalty_card_id' => $card->id]);

        app(DeleteCustomer::class)->handle($card->customer);

        $this->assertSame(0, Customer::count() + LoyaltyCard::count() + CardActivity::count() + PushSubscription::count() + MobilePass::count() + AppleMobilePassDevice::count());
        $this->assertNull($order->refresh()->loyalty_card_id);
    }

    public function test_the_owner_deletes_a_customer_from_the_page(): void
    {
        $card = $this->cardIn($this->shopWith());
        $customer = $card->customer;
        $this->actingAsOwnerOf($card->merchant);

        Livewire::test(ViewLoyaltyCard::class, ['record' => $card->code])
            ->callAction('deleteCustomer')
            ->assertRedirect(LoyaltyCardResource::getUrl());

        $this->assertModelMissing($customer);
    }

    public function test_the_history_opens_in_steps(): void
    {
        $card = $this->cardIn($this->shopWith());
        CardActivity::factory()->count(14)->create(['loyalty_card_id' => $card->id]);
        $this->actingAsOwnerOf($card->merchant);

        $page = Livewire::test(ViewLoyaltyCard::class, ['record' => $card->code]);
        $this->assertCount(10, $page->get('history'));

        $page->call('showMoreHistory');
        $this->assertCount(14, $page->get('history'));
        $this->assertFalse($page->get('hasMoreHistory'));
    }

    public function test_the_list_is_searched_by_name_and_by_part_of_the_phone_number(): void
    {
        $shop = $this->shopWith();
        $huda = $this->cardIn($shop, ['name' => 'Huda', 'phone' => '97336111222']);
        $sami = $this->cardIn($shop, ['name' => 'Sami', 'phone' => '97339333444']);
        $this->actingAsOwnerOf($shop);

        Livewire::test(ManageLoyaltyCards::class)
            ->searchTable('hud')
            ->assertCanSeeTableRecords([$huda])
            ->assertCanNotSeeTableRecords([$sami])
            ->searchTable('3933')
            ->assertCanSeeTableRecords([$sami])
            ->assertCanNotSeeTableRecords([$huda])
            ->searchTable('٣٦١١')
            ->assertCanSeeTableRecords([$huda])
            ->assertCanNotSeeTableRecords([$sami]);
    }

    public function test_a_search_without_results_does_not_claim_there_are_no_customers(): void
    {
        $shop = $this->shopWith();
        $this->actingAsOwnerOf($shop);

        $emptyList = Livewire::test(ManageLoyaltyCards::class)->assertSee(__('app.no_customers'));

        $this->cardIn($shop, ['name' => 'Huda']);

        $emptyList->searchTable('nobody')
            ->assertSee(__('app.no_results'))
            ->assertDontSee(__('app.no_customers'));
    }

    public function test_a_customer_of_another_shop_cannot_be_opened(): void
    {
        $card = LoyaltyCard::factory()->create();
        $shop = $this->shopWith();
        $owner = $this->memberOf($shop, MerchantRole::Owner);

        $this->actingAs($owner)->get("/app/{$shop->slug}/loyalty-cards/{$card->code}")->assertNotFound();
    }

    public function test_the_export_opens_in_excel_and_cannot_run_a_formula(): void
    {
        $shop = $this->shopWith();
        $this->cardIn($shop, ['name' => 'حصة', 'phone' => '97336111222'], ['stamps' => 4]);
        $this->cardIn($shop, ['name' => '=HYPERLINK("http://evil.test")']);
        LoyaltyCard::factory()->create();

        ob_start();
        CustomerExport::download($shop)->sendContent();
        $file = ob_get_clean();
        $rows = array_filter(explode("\n", trim($file)));

        $this->assertStringStartsWith("\xEF\xBB\xBF", $file);
        $this->assertCount(3, $rows, 'A heading and this shop\'s two customers.');
        $this->assertStringContainsString('حصة,97336111222', $file);
        $this->assertStringContainsString("'=HYPERLINK", $file);
    }

    public function test_a_birthday_given_at_the_till_is_saved_and_never_replaced(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $this->actingAsStaffOf($program->merchant);

        $page = Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '36551234', 'birth_day' => 15, 'birth_month' => 1])
            ->assertHasNoActionErrors();
        $page->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '36551234', 'birth_day' => 9, 'birth_month' => 9]);

        $this->assertSame('01-15', Customer::sole()->birthday->format('m-d'));
    }

    public function test_a_birthday_needs_a_day_that_exists_in_its_month(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $this->actingAsStaffOf($program->merchant);
        $customer = ['name' => 'Zainab', 'phone' => '36551234'];

        Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: [...$customer, 'birth_day' => 31, 'birth_month' => 4])
            ->assertHasActionErrors(['birth_day' => __('app.birthday_invalid')]);
        Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: [...$customer, 'birth_day' => 20])
            ->assertHasActionErrors(['birth_month' => __('app.birthday_incomplete')]);

        $this->assertSame(0, Customer::query()->count());
    }

    public function test_a_shop_without_offers_is_not_asked_for_a_birthday_and_keeps_the_one_it_has(): void
    {
        $card = $this->cardIn($this->shopWith(['loyalty_cards']), ['birthday' => '2000-04-20']);
        $this->actingAsOwnerOf($card->merchant);

        Livewire::test(ViewLoyaltyCard::class, ['record' => $card->code])
            ->assertDontSee(__('app.birthday'))
            ->callAction('editCustomer', ['name' => 'Maryam Ali', 'phone' => '39991234'])
            ->assertHasNoActionErrors();

        $this->assertSame('04-20', $card->customer->refresh()->birthday->format('m-d'));
    }
}
