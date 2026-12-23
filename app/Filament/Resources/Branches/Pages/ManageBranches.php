<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\Branches\BranchResource;
use App\Models\Branch;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * The shop's branches beside what they cost, because the subscription is billed per branch.
 */
class ManageBranches extends Page
{
    use InteractsWithShop;

    protected static string $resource = BranchResource::class;

    protected string $view = 'filament.resources.branches.index';

    public function getTitle(): string
    {
        return __('app.branches');
    }

    public function getSubheading(): string
    {
        return __('app.branches_subtitle');
    }

    protected function getHeaderActions(): array
    {
        $plan = static::shop()->plan;

        return [
            Action::make('newBranch')
                ->label(__('app.new_branch'))
                ->icon(Heroicon::OutlinedPlus)
                ->modalDescription($plan === null ? null : __('app.new_branch_cost', ['price' => Money::format($plan->price_per_branch)]))
                ->modalWidth('md')
                ->modalSubmitActionLabel(__('app.add'))
                ->schema([$this->nameField()])
                ->action(function (array $data): void {
                    static::shop()->branches()->create($data);
                    unset($this->branches);

                    Notification::make()->title(__('app.branch_added'))->success()->send();
                }),
        ];
    }

    /**
     * @return Collection<int, Branch>
     */
    #[Computed]
    public function branches(): Collection
    {
        return static::shop()->branches()->orderBy('id')->get();
    }

    public function editBranchAction(): Action
    {
        return Action::make('editBranch')
            ->modalHeading(__('app.edit_branch'))
            ->modalWidth('md')
            ->modalSubmitActionLabel(__('app.save'))
            ->fillForm(fn (array $arguments): array => ['name' => $this->branch($arguments)->name])
            ->schema([$this->nameField()])
            ->action(function (array $arguments, array $data): void {
                $this->branch($arguments)->update($data);
                unset($this->branches);

                Notification::make()->title(__('app.saved'))->success()->send();
            });
    }

    /**
     * The bill is per branch, so a shop always keeps at least one.
     */
    public function deleteBranchAction(): Action
    {
        return Action::make('deleteBranch')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(fn (array $arguments): string => __('app.delete_branch', ['name' => $this->branch($arguments)->name]))
            ->modalDescription(__('app.delete_branch_help'))
            ->modalSubmitActionLabel(__('app.delete'))
            ->action(function (array $arguments): void {
                abort_unless($this->branches->count() > 1, 403);

                $this->branch($arguments)->delete();
                unset($this->branches);

                Notification::make()->title(__('app.branch_deleted'))->success()->send();
            });
    }

    protected function nameField(): TextInput
    {
        return TextInput::make('name')
            ->label(__('app.branch_name'))
            ->placeholder(__('app.branch_placeholder'))
            ->required()
            ->maxLength(60);
    }

    /**
     * @param  array{branch?: int|string}  $arguments
     */
    protected function branch(array $arguments): Branch
    {
        /** @var Branch */
        return static::shop()->branches()->findOrFail($arguments['branch'] ?? null);
    }
}
