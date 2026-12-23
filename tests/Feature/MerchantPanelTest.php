<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\ScanCard;
use App\Filament\Pages\Tenancy\RegisterMerchant;
use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use App\Filament\Resources\LoyaltyPrograms\Pages\EditLoyaltyProgram;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_correcting_the_sign_up_form_does_not_lock_the_person_out(): void
    {
        Filament::setCurrentPanel('merchant');
        $page = Livewire::test(Register::class)
            ->fillForm(['name' => 'Huda', 'email' => 'huda@example.com', 'password' => 'secret-pass', 'passwordConfirmation' => 'another']);

        foreach (range(1, 3) as $mistake) {
            $page->call('register')->assertHasFormErrors(['password']);
        }

        $page->fillForm(['passwordConfirmation' => 'secret-pass'])
            ->call('register')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs(User::query()->where('email', 'huda@example.com')->sole());
    }

    public function test_guessing_emails_with_the_sign_up_form_is_stopped(): void
    {
        Filament::setCurrentPanel('merchant');
        $page = Livewire::test(Register::class);

        foreach (range(1, 10) as $guess) {
            $page->fillForm(['email' => "guess{$guess}@example.com"])->call('register')->assertHasFormErrors(['name']);
        }

        $page->call('register')->assertNotified();
    }

    public function test_registering_a_shop_makes_the_user_its_owner_with_a_starter_card(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Filament::setCurrentPanel('merchant');

        Livewire::test(RegisterMerchant::class)
            ->fillForm(['name' => 'Bean Bar', 'reward_label' => 'قهوة مجانية'])
            ->call('register')
            ->assertHasNoFormErrors();

        $merchant = Merchant::sole();
        $this->assertTrue($user->isOwnerOf($merchant));
        $this->assertSame('قهوة مجانية', $merchant->activeProgram()->reward_label);
    }

    public function test_spaces_around_a_name_are_dropped_but_a_password_stays_as_typed(): void
    {
        Filament::setCurrentPanel('merchant');

        Livewire::test(Register::class)
            ->fillForm(['name' => '  Huda ', 'email' => 'huda@example.com', 'password' => ' secret-pass ', 'passwordConfirmation' => ' secret-pass '])
            ->call('register')
            ->assertHasNoFormErrors();

        $user = User::sole();
        $this->assertSame('Huda', $user->name);
        $this->assertTrue(Hash::check(' secret-pass ', $user->password));
    }

    public function test_a_shop_with_a_long_name_gets_a_card_it_can_save(): void
    {
        Plan::factory()->create();
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('merchant');
        Livewire::test(RegisterMerchant::class)
            ->fillForm(['name' => str_repeat('قهوة ', 12), 'reward_label' => 'قهوة مجانية'])
            ->call('register')
            ->assertHasNoFormErrors();

        $shop = Merchant::sole();
        $this->actingInPanel(auth()->user(), $shop);

        Livewire::test(EditLoyaltyProgram::class, ['record' => $shop->activeProgram()->id])->call('save')->assertHasNoFormErrors();
    }

    public function test_a_user_cannot_open_another_merchants_panel(): void
    {
        $mine = Merchant::factory()->create();
        $theirs = Merchant::factory()->create();
        $user = $this->memberOf($mine, MerchantRole::Owner);

        $this->actingAs($user)->get("/app/{$mine->slug}/scan-card")->assertOk();
        $this->actingAs($user)->get("/app/{$theirs->slug}/scan-card")->assertNotFound();
    }

    public function test_cashiers_cannot_manage_loyalty_programs(): void
    {
        $merchant = Merchant::factory()->create();

        $this->actingInPanel($this->memberOf($merchant, MerchantRole::Staff), $merchant);
        $this->assertFalse(LoyaltyProgramResource::canAccess());

        $this->actingInPanel($this->memberOf($merchant, MerchantRole::Owner), $merchant);
        $this->assertTrue(LoyaltyProgramResource::canAccess());
    }

    public function test_the_cashier_can_find_a_card_and_add_a_stamp(): void
    {
        $card = LoyaltyCard::factory()->create();
        $cashier = $this->memberOf($card->merchant, MerchantRole::Staff);
        $this->actingInPanel($cashier, $card->merchant);

        Livewire::test(ScanCard::class)
            ->set('search', strtolower($card->code))
            ->call('lookup')
            ->assertSet('cardId', $card->id)
            ->assertSee($card->customer->name)
            ->call('addStamp', 1)
            ->assertNotified(trans_choice('app.stamps_added', 1, ['count' => 1]));

        $this->assertSame(1, $card->refresh()->stamps);
        $this->assertDatabaseHas('card_activities', ['loyalty_card_id' => $card->id, 'user_id' => $cashier->id]);
    }

    public function test_the_cashier_can_find_a_card_by_phone_number(): void
    {
        $card = LoyaltyCard::factory()->create();
        $card->customer->update(['phone' => '97336123456']);
        $this->actingInPanel($this->memberOf($card->merchant, MerchantRole::Staff), $card->merchant);

        Livewire::test(ScanCard::class)
            ->set('search', '3612 3456')
            ->call('lookup')
            ->assertSet('cardId', $card->id);
    }

    public function test_the_cashier_cannot_find_another_merchants_card(): void
    {
        $otherCard = LoyaltyCard::factory()->create();
        $merchant = Merchant::factory()->create();
        $this->actingInPanel($this->memberOf($merchant, MerchantRole::Staff), $merchant);

        Livewire::test(ScanCard::class)
            ->set('search', $otherCard->code)
            ->call('lookup')
            ->assertSet('cardId', null)
            ->assertHasErrors('search');
    }

    public function test_scanning_something_else_closes_the_card_of_the_previous_customer(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->actingInPanel($this->memberOf($card->merchant, MerchantRole::Staff), $card->merchant);

        Livewire::test(ScanCard::class)
            ->call('lookupScanned', $card->code)
            ->assertSet('cardId', $card->id)
            ->call('lookupScanned', 'https://menu.example.com/lunch')
            ->assertSet('cardId', null)
            ->assertHasErrors('search')
            ->assertSee(__('app.scanned_not_a_card'))
            ->call('addStamp', 1);

        $this->assertSame(0, $card->refresh()->stamps);
    }

    public function test_redeeming_without_a_reward_shows_an_error(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->actingInPanel($this->memberOf($card->merchant, MerchantRole::Staff), $card->merchant);

        Livewire::test(ScanCard::class)
            ->call('lookupScanned', $card->code)
            ->call('redeem')
            ->assertNotified(__('app.no_reward_available'));

        $this->assertSame(0, $card->refresh()->rewards_redeemed);
    }

    public function test_the_cashier_registers_a_customer_and_gets_the_card_link_to_show_them(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $this->actingInPanel($this->memberOf($program->merchant, MerchantRole::Staff), $program->merchant);

        $page = Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '3655 1234'])
            ->assertHasNoActionErrors()
            ->assertNotified(__('app.customer_registered'))
            ->assertSet('showCardLink', true);

        $card = LoyaltyCard::sole();
        $this->assertSame('97336551234', $card->customer->phone);
        $this->assertSame($program->id, $card->loyalty_program_id);
        $page->assertSet('cardId', $card->id)
            ->assertSee(route('cards.show', $card))
            ->assertSee('https://wa.me/97336551234', false);
    }

    public function test_registering_an_existing_number_reopens_that_customers_card(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $this->actingInPanel($this->memberOf($program->merchant, MerchantRole::Staff), $program->merchant);

        Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '36551234'])
            ->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '+973 3655 1234'])
            ->assertNotified(__('app.customer_already_registered'));

        $this->assertSame(1, LoyaltyCard::count());
    }

    public function test_a_customer_can_be_registered_with_a_number_typed_on_an_arabic_keyboard(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $this->actingAsStaffOf($program->merchant);

        Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', ['name' => 'نورة', 'phone' => '+٩٧٣ ٣٩٩٩ ٠٠٠١'])
            ->assertHasNoActionErrors();

        $this->assertSame('97339990001', $program->merchant->customers()->sole()->phone);
    }

    public function test_registration_rejects_an_invalid_phone_number(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $this->actingInPanel($this->memberOf($program->merchant, MerchantRole::Staff), $program->merchant);

        Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '123'])
            ->assertHasActionErrors(['phone']);

        $this->assertSame(0, LoyaltyCard::count());
    }

    public function test_registration_needs_an_active_loyalty_program(): void
    {
        $merchant = Merchant::factory()->create();
        $this->actingInPanel($this->memberOf($merchant, MerchantRole::Staff), $merchant);

        Livewire::test(ScanCard::class)
            ->callAction('registerCustomer', data: ['name' => 'Zainab', 'phone' => '36551234'])
            ->assertNotified(__('app.no_active_program'));

        $this->assertSame(0, LoyaltyCard::count());
    }
}
