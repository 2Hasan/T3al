<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Concerns\AllowsCorrections;
use App\Filament\Pages\Tenancy\RegisterMerchant;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register as FilamentRegister;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class Register extends FilamentRegister
{
    use AllowsCorrections;

    /**
     * The price list on the home page links here with the plan the visitor chose.
     */
    public function mount(): void
    {
        RegisterMerchant::rememberPlan(request()->query('plan'));

        parent::mount();
    }

    public function getHeading(): string|Htmlable|null
    {
        return __('app.register_heading', ['days' => config('t3al.trial_days')]);
    }

    public function getSubheading(): Htmlable
    {
        return new HtmlString(e(__('app.have_account')).' '.$this->loginAction->toHtml());
    }

    public function register(): ?RegistrationResponse
    {
        return $this->isFormCorrect() ? parent::register() : null;
    }

    public function loginAction(): Action
    {
        return parent::loginAction()->label(__('app.sign_in_here'));
    }

    protected function getNameFormComponent(): Component
    {
        return parent::getNameFormComponent()->label(__('app.your_name'));
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->validationMessages(['unique' => __('app.email_registered')]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->helperText(__('app.password_help'))
            ->validationMessages(['same' => __('app.passwords_differ')]);
    }
}
