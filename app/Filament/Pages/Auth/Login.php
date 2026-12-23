<?php

namespace App\Filament\Pages\Auth;

use Filament\Actions\Action;
use Filament\Auth\Pages\Login as FilamentLogin;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class Login extends FilamentLogin
{
    public function getHeading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return parent::getHeading();
        }

        return Filament::getCurrentPanel()?->getId() === 'admin'
            ? __('app.login_admin_heading')
            : __('app.login_heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication) || ! Filament::hasRegistration()) {
            return parent::getSubheading();
        }

        return new HtmlString(e(__('app.no_account_yet')).' '.$this->registerAction->toHtml());
    }

    public function registerAction(): Action
    {
        return parent::registerAction()->label(__('app.register_your_shop'));
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages(['data.email' => __('app.wrong_login')]);
    }
}
