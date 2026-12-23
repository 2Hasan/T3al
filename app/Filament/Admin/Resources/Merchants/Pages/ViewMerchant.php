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

class ViewMerchant extends ViewRecord
{
    protected static string $resource = MerchantResource::class;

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

                $this->replaceMountedAction('showPasswordLink', [
                    'name' => $owner->name,
                    'url' => Filament::getPanel('merchant')->getResetPasswordUrl(Password::broker()->createToken($owner), $owner),
                ]);
            });
    }

    public function showPasswordLinkAction(): Action
    {
        return Action::make('showPasswordLink')
            ->modalHeading(fn (array $arguments): string => __('app.password_link_ready', ['name' => $arguments['name']]))
            ->modalDescription(__('app.password_link_send'))
            ->modalContent(fn (array $arguments) => view('filament.forms.copy-link', ['url' => $arguments['url'], 'openLabel' => null]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('app.close'))
            ->modalWidth('lg');
    }
}
