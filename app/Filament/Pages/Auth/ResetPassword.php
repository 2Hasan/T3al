<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Concerns\AllowsCorrections;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as FilamentResetPassword;
use Filament\Schemas\Components\Component;

/**
 * Where the link of the "new password" email leads.
 */
class ResetPassword extends FilamentResetPassword
{
    use AllowsCorrections;

    public function getTitle(): string
    {
        return __('app.choose_new_password');
    }

    public function getHeading(): string
    {
        return __('app.choose_new_password');
    }

    public function resetPassword(): ?PasswordResetResponse
    {
        return $this->isFormCorrect() ? parent::resetPassword() : null;
    }

    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()->label(__('app.save_password'));
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->helperText(__('app.password_help'))
            ->validationMessages(['same' => __('app.passwords_differ')]);
    }
}
