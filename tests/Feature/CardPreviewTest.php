<?php

namespace Tests\Feature;

use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use App\Filament\Resources\LoyaltyPrograms\Pages\CreateLoyaltyProgram;
use App\Filament\Resources\LoyaltyPrograms\Pages\EditLoyaltyProgram;
use App\Filament\Resources\LoyaltyPrograms\Pages\ManageLoyaltyPrograms;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Support\CardPalette;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CardPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_preview_draws_what_the_owner_typed(): void
    {
        $this->actingAsOwnerOf($this->shopWith());

        $typed = [
            'name' => 'Preview Coffee Card',
            'reward_label' => 'Free latte',
            'stamps_required' => 8,
            'background_color' => '#123456',
        ];

        Livewire::test(CreateLoyaltyProgram::class)
            ->fillForm($typed)
            ->assertSchemaStateSet(['name' => 'Preview Coffee Card']);

        $html = view('filament.forms.card-preview', [
            'preview' => LoyaltyProgramResource::previewData(fn (string $key) => $typed[$key] ?? null),
        ])->render();

        $this->assertStringContainsString('Preview Coffee Card', $html);
        $this->assertStringContainsString('Free latte', $html);
        $this->assertStringContainsString('#123456', $html);
        $this->assertStringContainsString(__('app.stamps_of', ['count' => 3, 'total' => 8]), $html);
    }

    public function test_invalid_colours_never_reach_the_preview(): void
    {
        $data = LoyaltyProgramResource::previewData(
            fn (string $key) => match ($key) {
                'background_color' => 'red;"><script>alert(1)</script>',
                'foreground_color' => '#ffffff',
                default => null,
            }
        );

        $this->assertSame(CardPalette::all()[CardPalette::DEFAULT]['background'], $data['background']);
        $this->assertSame('#FFFFFF', $data['foreground']);
    }

    public function test_a_mistake_disappears_once_its_field_is_corrected(): void
    {
        $this->actingAsOwnerOf($this->shopWith());

        Livewire::test(CreateLoyaltyProgram::class)
            ->call('create')
            ->assertHasFormErrors(['name', 'reward_label'])
            ->set('data.reward_label', 'Free latte')
            ->assertHasNoFormErrors(['reward_label'])
            ->assertHasFormErrors(['name']);
    }

    public function test_a_new_card_replaces_the_one_new_customers_get(): void
    {
        $shop = $this->shopWith();
        $previous = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $this->actingAsOwnerOf($shop);

        Livewire::test(CreateLoyaltyProgram::class)
            ->fillForm(['name' => 'Tea card', 'reward_label' => 'Free tea', 'stamps_required' => 6])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('Tea card', $shop->activeProgram()->name);
        $this->assertFalse($previous->refresh()->is_active);
    }

    public function test_choosing_a_ready_palette_sets_all_three_colours(): void
    {
        $this->actingAsOwnerOf($this->shopWith());
        $palettes = CardPalette::all();
        $other = array_key_last($palettes);

        Livewire::test(CreateLoyaltyProgram::class)
            ->set('data.palette', $other)
            ->assertSchemaStateSet([
                'background_color' => $palettes[$other]['background'],
                'foreground_color' => $palettes[$other]['foreground'],
                'label_color' => $palettes[$other]['label'],
            ]);
    }

    public function test_the_number_of_stamps_cannot_change_on_a_card_customers_already_have(): void
    {
        $shop = $this->shopWith();
        $program = LoyaltyProgram::factory()->stampsRequired(10)->create(['merchant_id' => $shop->id]);
        $this->actingAsOwnerOf($shop);

        Livewire::test(EditLoyaltyProgram::class, ['record' => $program->getRouteKey()])
            ->fillForm(['name' => 'New name', 'stamps_required' => 3])
            ->call('save')
            ->assertHasNoFormErrors();

        $program->refresh();
        $this->assertSame('New name', $program->name);
        $this->assertSame(10, $program->stamps_required);
    }

    public function test_an_earlier_card_can_be_given_to_new_customers_again(): void
    {
        $shop = $this->shopWith();
        $earlier = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id, 'is_active' => false]);
        $current = LoyaltyProgram::factory()->create(['merchant_id' => $shop->id]);
        $card = LoyaltyCard::factory()->create(['loyalty_program_id' => $current->id]);
        $this->actingAsOwnerOf($shop);

        Livewire::test(ManageLoyaltyPrograms::class)
            ->callAction(TestAction::make('makeCurrent')->arguments(['program' => $earlier->id]))
            ->assertHasNoActionErrors();

        $this->assertTrue($earlier->is($shop->activeProgram()));
        $this->assertFalse($current->refresh()->is_active);
        $this->assertTrue($current->is($card->refresh()->loyaltyProgram), 'Customers keep the card they collect on.');
    }
}
