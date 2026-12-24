<?php

namespace App\Filament\Admin\Resources\Merchants\Pages;

use App\Filament\Admin\Resources\Merchants\MerchantResource;
use App\Models\Merchant;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Locked;

class ViewMerchant extends ViewRecord
{
    protected static string $resource = MerchantResource::class;

    /**
     * The link that was just created. It is kept here because a window's own arguments can also
     * come from the address bar, where a stranger could put a link of their own.
     *
     * @var array{name: string, url: string}|null
     */
    #[Locked]
    public ?array $passwordLink = null;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            MerchantResource::recordPaymentAction(),
            EditAction::make()
                ->modalWidth('lg')
                ->color('gray')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->after(fn () => MerchantResource::announceChange($this)),
            ActionGroup::make([
                MerchantResource::extendTrialAction(),
                MerchantResource::activateAction(),
                $this->createPasswordLinkAction(),
                MerchantResource::suspendAction(),
            ])
                ->label(__('app.more'))
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * A one-time link that lets the owner choose a new password. The admin sends it to an
     * owner who cannot sign in, which matters most while email is not set up.
     */
    protected function createPasswordLinkAction(): Action
    {
        return Action::make('createPasswordLink')
            ->label(__('app.password_link'))
            ->icon(Heroicon::OutlinedKey)
            ->color('gray')
            ->visible(fn (Merchant $record): bool => $record->owners->isNotEmpty())
            ->modalHeading(__('app.password_link'))
            ->modalDescription(__('app.password_link_help', ['minutes' => config('auth.passwords.users.expire')]))
            ->modalSubmitActionLabel(__('app.create_link'))
            ->modalWidth('lg')
            ->schema([
                Select::make('owner')
                    ->label(__('app.owner'))
                    ->options(fn (Merchant $record): array => $record->owners->pluck('name', 'id')->all())
                    ->default(fn (Merchant $record): ?int => $record->owners->first()?->id)
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(function (Merchant $record, array $data): void {
                $owner = $record->owners()->findOrFail($data['owner']);

                $this->passwordLink = [
                    'name' => $owner->name,
                    'url' => Filament::getPanel('merchant')->getResetPasswordUrl(Password::broker()->createToken($owner), $owner),
                ];
                $this->replaceMountedAction('showPasswordLink');
            });
    }

    public function showPasswordLinkAction(): Action
    {
        return Action::make('showPasswordLink')
            ->visible(fn (): bool => $this->passwordLink !== null)
            ->modalHeading(fn (): string => __('app.password_link_ready', ['name' => $this->passwordLink['name']]))
            ->modalDescription(__('app.password_link_send'))
            ->modalContent(fn () => view('filament.forms.copy-link', ['url' => $this->passwordLink['url'], 'openLabel' => null]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('app.close'))
            ->modalWidth('lg');
    }
}
