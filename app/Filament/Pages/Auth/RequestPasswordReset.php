<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Concerns\AllowsCorrections;
use App\Support\MailSettings;
use Filament\Actions\Action;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as FilamentRequestPasswordReset;
use Filament\Notifications\Notification;

class RequestPasswordReset extends FilamentRequestPasswordReset
{
    use AllowsCorrections;

    /**
     * Without email settings the message would never arrive, so the person is told what
     * to do instead of waiting for it.
     */
    public function request(): void
    {
        if (! MailSettings::isConfigured()) {
            Notification::make()
                ->title(__('app.reset_mail_unavailable'))
                ->body(__('app.reset_mail_unavailable_help'))
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        if ($this->isFormCorrect()) {
            parent::request();
        }
    }

    public function loginAction(): Action
    {
        return parent::loginAction()->label(__('app.back_to_login'));
    }

    protected function getRequestFormAction(): Action
    {
        return parent::getRequestFormAction()->label(__('app.send_reset_link'));
    }
}
