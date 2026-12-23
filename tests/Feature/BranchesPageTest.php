<?php

namespace Tests\Feature;

use App\Filament\Resources\Branches\Pages\ManageBranches;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BranchesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_adds_renames_and_removes_a_branch(): void
    {
        $shop = $this->shopWith();
        $shop->branches()->create(['name' => 'Seef']);
        $this->actingAsOwnerOf($shop);

        $page = Livewire::test(ManageBranches::class)
            ->callAction('newBranch', ['name' => 'Riffa'])
            ->assertHasNoActionErrors()
            ->assertSee('Riffa');

        $branch = $shop->branches()->where('name', 'Riffa')->sole();
        $this->assertSame('6.000', $shop->monthlyAmount(), 'The bill is per branch.');

        $page->callAction(TestAction::make('editBranch')->arguments(['branch' => $branch->id]), ['name' => 'Muharraq'])
            ->assertHasNoActionErrors();
        $this->assertSame('Muharraq', $branch->refresh()->name);

        $page->callAction(TestAction::make('deleteBranch')->arguments(['branch' => $branch->id]))->assertHasNoActionErrors();
        $this->assertModelMissing($branch);
    }

    public function test_the_last_branch_stays(): void
    {
        $shop = $this->shopWith();
        $branch = $shop->branches()->create(['name' => 'Seef']);
        $this->actingAsOwnerOf($shop);

        Livewire::test(ManageBranches::class)
            ->callAction(TestAction::make('deleteBranch')->arguments(['branch' => $branch->id]))
            ->assertForbidden();

        $this->assertModelExists($branch);
    }

    public function test_a_branch_of_another_shop_cannot_be_changed(): void
    {
        $theirs = $this->shopWith()->branches()->create(['name' => 'Theirs']);
        $shop = $this->shopWith();
        $shop->branches()->createMany([['name' => 'A'], ['name' => 'B']]);
        $this->actingAsOwnerOf($shop);

        Livewire::test(ManageBranches::class)
            ->call('mountAction', 'deleteBranch', ['branch' => $theirs->id])
            ->assertNotFound();

        $this->assertModelExists($theirs);
    }
}
