<?php

namespace App\Filament\Admin\Pages;

use App\Enums\PanelSection;
use App\Models\AppSetting;
use App\Support\SupportContact;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * How shops reach the platform and where they transfer the subscription. Shops see these
 * details on their subscription page, and the public site uses the WhatsApp number.
 */
class BillingSettings extends Page
{
    protected string $view = 'filament.admin.pages.settings-form';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Settings;

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('app.billing_settings');
    }

    public function getTitle(): string
    {
        return __('app.billing_settings');
    }

    public function getSubheading(): string
    {
        return __('app.billing_settings_subtitle');
    }

    public function mount(): void
    {
        $this->form->fill(SupportContact::details());
    }

    /**
     * The card shops see, drawn from what is typed so far.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'aside' => 'filament.admin.pages.billing-preview',
            'contact' => $this->data,
            'payUrl' => SupportContact::linkTo($this->data['whatsapp'] ?? null, ''),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('app.support_contact'))
                    ->description(__('app.support_contact_help'))
                    ->schema([
                        TextInput::make('whatsapp')
                            ->label(__('app.whatsapp_number'))
                            ->helperText(__('app.whatsapp_number_help'))
                            ->placeholder('97336000000')
                            ->tel()
                            ->regex('/^\+?[0-9 ]{8,20}$/')
                            ->validationMessages(['regex' => __('app.invalid_whatsapp')])
                            ->live(onBlur: true)
                            ->extraInputAttributes(['dir' => 'ltr']),
                    ]),
                Section::make(__('app.bank_details'))
                    ->description(__('app.bank_details_help'))
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('bank_name')->label(__('app.bank_name'))->maxLength(80)->live(onBlur: true),
                        TextInput::make('account_name')->label(__('app.account_name'))->maxLength(120)->live(onBlur: true),
                        TextInput::make('iban')
                            ->label(__('app.iban'))
                            ->placeholder('BH00BANK00000000000000')
                            ->maxLength(40)
                            ->live(onBlur: true)
                            ->extraInputAttributes(['dir' => 'ltr'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(str_replace(' ', '', $state)) : null)
                            ->regex('/^[A-Za-z]{2}[0-9]{2}[A-Za-z0-9 ]{10,34}$/')
                            ->validationMessages(['regex' => __('app.invalid_iban')]),
                        TextInput::make('benefit')
                            ->label(__('app.benefit_number'))
                            ->tel()
                            ->maxLength(40)
                            ->live(onBlur: true)
                            ->extraInputAttributes(['dir' => 'ltr']),
                        Textarea::make('instructions')
                            ->label(__('app.pay_instructions'))
                            ->placeholder(__('app.pay_instructions_placeholder'))
                            ->rows(3)
                            ->maxLength(500)
                            ->live(onBlur: true)
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        AppSetting::store(AppSetting::BILLING, $this->form->getState());

        Notification::make()->title(__('app.saved'))->success()->send();
    }
}
