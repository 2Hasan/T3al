<?php

namespace Tests\Feature;

use App\Enums\MerchantRole;
use App\Filament\Pages\Tenancy\EditShop;
use App\Filament\Pages\Tenancy\RegisterMerchant;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ShopSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_the_owner_uploads_a_logo_and_everyone_can_see_it(): void
    {
        $shop = $this->shopWith();
        $this->actingAsOwnerOf($shop);

        Livewire::test(EditShop::class)
            ->fillForm(['name' => 'مقهى السيف', 'logo_path' => UploadedFile::fake()->image('logo.png', 400, 400)])
            ->call('save')
            ->assertHasNoFormErrors();

        $shop->refresh();
        $this->assertSame('مقهى السيف', $shop->name);
        Storage::disk('local')->assertExists($shop->logo_path);

        auth()->logout();
        $this->get($shop->logoUrl())->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_a_replaced_logo_is_deleted_from_the_server(): void
    {
        Storage::disk('local')->put('logos/old.png', 'x');
        $shop = $this->shopWith(attributes: ['logo_path' => 'logos/old.png']);
        $this->actingAsOwnerOf($shop);

        // The picker takes the old picture out before it uploads the new one.
        Livewire::test(EditShop::class)
            ->set('data.logo_path', [])
            ->fillForm(['logo_path' => UploadedFile::fake()->image('new.png', 400, 400)])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('local')->assertMissing('logos/old.png');
        Storage::disk('local')->assertExists($shop->refresh()->logo_path);
    }

    public function test_a_changed_path_cannot_turn_another_file_into_the_logo(): void
    {
        Storage::disk('local')->put('certificates/pass.p12', 'secret');
        Storage::disk('local')->put('logos/another-shop.png', 'x');
        $shop = $this->shopWith();
        $this->actingAsOwnerOf($shop);

        foreach (['certificates/pass.p12', 'logos/another-shop.png', 'logos/../certificates/pass.p12'] as $path) {
            Livewire::test(EditShop::class)
                ->set('data.logo_path', ['file' => $path])
                ->call('save')
                ->assertHasFormErrors(['logo_path']);
        }

        $this->assertNull($shop->refresh()->logo_path);
    }

    public function test_nothing_outside_the_logo_folder_is_served_as_a_logo(): void
    {
        Storage::disk('local')->put('certificates/pass.p12', 'secret');

        foreach (['certificates/pass.p12', 'logos/../certificates/pass.p12'] as $path) {
            $this->get($this->shopWith(attributes: ['logo_path' => $path])->logoUrl())->assertNotFound();
        }
    }

    public function test_a_file_that_can_carry_a_script_is_refused_as_a_logo(): void
    {
        $shop = $this->shopWith();
        $this->actingAsOwnerOf($shop);

        Livewire::test(EditShop::class)
            ->fillForm(['logo_path' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])
            ->call('save')
            ->assertHasFormErrors(['logo_path']);

        $this->assertNull($shop->refresh()->logo_path);
    }

    public function test_the_owner_renews_the_counter_screen_link(): void
    {
        $shop = $this->shopWith();
        $old = $shop->displayUrl();
        $this->actingAsOwnerOf($shop);

        Livewire::test(EditShop::class)
            ->callAction(TestAction::make('renewDisplayLink')->schemaComponent())
            ->assertNotified(__('app.display_link_renewed'));

        $this->assertNotSame($old, $shop->refresh()->displayUrl());
    }

    public function test_a_cashier_cannot_save_the_shop_settings(): void
    {
        $shop = $this->shopWith();
        $this->actingAsStaffOf($shop);

        Livewire::test(EditShop::class)->assertNotFound();
    }

    public function test_a_new_shop_starts_a_trial_on_the_first_plan_on_offer(): void
    {
        Plan::factory()->create(['is_active' => false, 'sort_order' => 0]);
        $first = Plan::factory()->create(['sort_order' => 1]);
        Plan::factory()->create(['sort_order' => 2]);
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('merchant');

        Livewire::test(RegisterMerchant::class)
            ->fillForm(['name' => 'مقهى', 'reward_label' => 'قهوة'])
            ->call('register')
            ->assertHasNoFormErrors();

        $shop = Merchant::sole();
        $this->assertTrue($first->is($shop->plan));
        $this->assertSame(config('t3al.trial_days'), $shop->daysLeft());
        $this->assertSame(1, $shop->branches()->count());
        $this->assertSame(MerchantRole::Owner, $shop->roleOf(auth()->user()));
    }
}
