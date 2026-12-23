<?php

namespace App\Filament\Admin\Pages;

use App\Enums\PanelSection;
use App\Mail\TestMessage;
use App\Models\AppSetting;
use App\Models\User;
use App\Support\MailSettings as ApplyMailSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * SMTP settings for every email the platform sends: team invitations, password resets and
 * renewal reminders. Saved here, so the server's .env does not have to change.
 */
class MailSettings extends Page
{
    protected string $view = 'filament.admin.pages.settings-form';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Settings;

    protected static ?int $navigationSort = 2;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('app.mail_settings');
    }

    public function getTitle(): string
    {
        return __('app.mail_settings');
    }

    public function getSubheading(): string
    {
        return __('app.mail_settings_subtitle');
    }

    public function mount(): void
    {
        $this->form->fill(array_merge([
            'port' => 587,
            'encryption' => 'tls',
            'from_name' => 'T3al',
        ], AppSetting::mail(), ['password' => '']));
    }

    protected function getHeaderActions(): array
    {
        return [$this->sendTestAction()];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'aside' => 'filament.admin.pages.mail-uses',
            'isConfigured' => ApplyMailSettings::isConfigured(),
        ];
    }

    public function sendTestAction(): Action
    {
        return Action::make('sendTest')
            ->label(__('app.mail_send_test'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('gray')
            ->modalHeading(__('app.mail_send_test'))
            ->modalDescription(__('app.mail_send_test_help'))
            ->modalSubmitActionLabel(__('app.send'))
            ->modalWidth('md')
            ->fillForm(function (): array {
                /** @var User $admin */
                $admin = Filament::auth()->user();

                return ['email' => $admin->email];
            })
            ->schema([
                TextInput::make('email')
                    ->label(__('app.email'))
                    ->email()
                    ->required()
                    ->extraInputAttributes(['dir' => 'ltr']),
            ])
            ->action(fn (array $data) => $this->sendTest($data['email']));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('app.mail_server'))
                    ->description(__('app.mail_server_help'))
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('host')
                            ->label(__('app.mail_host'))
                            ->placeholder('smtp.example.com')
                            ->required()
                            ->maxLength(190)
                            ->columnSpanFull()
                            ->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('port')
                            ->label(__('app.mail_port'))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(65535)
                            ->required()
                            ->extraInputAttributes(['dir' => 'ltr']),
                        Select::make('encryption')
                            ->label(__('app.mail_encryption'))
                            ->options(['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => __('app.none')])
                            ->selectablePlaceholder(false)
                            ->required(),
                        TextInput::make('username')
                            ->label(__('app.mail_username'))
                            ->maxLength(190)
                            ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']),
                        TextInput::make('password')
                            ->label(__('app.mail_password'))
                            ->password()
                            ->revealable()
                            ->helperText(fn (): ?string => filled(AppSetting::mail()['password'] ?? null) ? __('app.mail_password_help') : null)
                            ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'new-password']),
                    ]),
                Section::make(__('app.mail_sender'))
                    ->description(__('app.mail_sender_help'))
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('from_name')
                            ->label(__('app.mail_from_name'))
                            ->required()
                            ->maxLength(100),
                        TextInput::make('from_address')
                            ->label(__('app.mail_from_address'))
                            ->email()
                            ->required()
                            ->extraInputAttributes(['dir' => 'ltr']),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        // An empty password field keeps the stored password.
        if (blank($state['password'] ?? null)) {
            $state['password'] = AppSetting::mail()['password'] ?? '';
        }

        AppSetting::storeMail($state);
        ApplyMailSettings::apply();

        $this->data['password'] = '';

        Notification::make()->title(__('app.mail_saved'))->success()->send();
    }

    /**
     * Uses the saved settings, not what is typed but not yet saved.
     */
    public function sendTest(string $email): void
    {
        ApplyMailSettings::apply();

        if (! ApplyMailSettings::isConfigured()) {
            Notification::make()->title(__('app.mail_test_failed'))->body(__('app.mail_not_configured'))->danger()->send();

            return;
        }

        try {
            Mail::to($email)->send(new TestMessage);

            Notification::make()->title(__('app.mail_test_sent'))->body(__('app.mail_test_sent_help', ['email' => $email]))->success()->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title(__('app.mail_test_failed'))
                ->body(self::explain($exception->getMessage()))
                ->danger()
                ->persistent()
                ->send();
        }
    }

    /**
     * What to check, in plain words, followed by the answer of the mail server.
     */
    protected static function explain(string $answer): string
    {
        $advice = match (true) {
            str_contains($answer, 'Failed to authenticate') => __('app.mail_test_wrong_login'),
            str_contains($answer, 'Connection could not be established') => __('app.mail_test_no_connection'),
            default => __('app.mail_test_refused'),
        };

        return e($advice).'<br><small dir="ltr">'.e(Str::limit($answer, 200)).'</small>';
    }
}
