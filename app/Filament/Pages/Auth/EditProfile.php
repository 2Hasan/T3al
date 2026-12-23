<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as FilamentEditProfile;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * The signed-in person's own name, email and password, in both panels.
 */
class EditProfile extends FilamentEditProfile
{
    public static function getLabel(): string
    {
        return __('app.my_account');
    }

    public function getSubheading(): string
    {
        return __('app.my_account_subtitle');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('app.your_details'))->schema([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
            ]),
            Section::make(__('app.password'))
                ->description(__('app.new_password_help'))
                ->schema([
                    $this->getPasswordFormComponent(),
                    $this->getPasswordConfirmationFormComponent(),
                ]),
            // Asked for only when the email or the password is about to change.
            Section::make()
                ->schema([$this->getCurrentPasswordFormComponent()])
                ->visible(fn (Get $get): bool => filled($get('password')) || $get('email') !== $this->getUser()->getAttributeValue('email')),
        ]);
    }

    protected function getNameFormComponent(): Component
    {
        return parent::getNameFormComponent()->autofocus(false);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->extraInputAttributes(['dir' => 'ltr', 'class' => 'rtl:text-right'])
            ->validationMessages(['unique' => __('app.email_in_use')]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->helperText(__('app.password_help'))
            ->validationMessages(['same' => __('app.passwords_differ')]);
    }
}
