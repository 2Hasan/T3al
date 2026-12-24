<?php

namespace App\Filament\Admin\Pages;

use App\Enums\PanelSection;
use App\Exceptions\WalletFileRefused;
use App\Support\AppleCertificate;
use App\Support\AppleWallet;
use App\Support\Digits;
use App\Support\GoogleWallet;
use App\Support\WalletSettings as SavedWallets;
use App\Support\WalletTrial;
use BackedEnum;
use chillerlan\QRCode\QRCode;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Connects the platform to Apple Wallet and Google Wallet, so that customers can keep their card
 * on their phone. One account of each serves every shop.
 */
class WalletSettings extends Page
{
    /** Certificates and keys take a few kilobytes. */
    private const MAX_FILE_KILOBYTES = 100;

    protected string $view = 'filament.admin.pages.wallet-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Settings;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('app.wallet_settings');
    }

    public function getTitle(): string
    {
        return __('app.wallet_settings');
    }

    public function getSubheading(): string
    {
        return __('app.wallet_settings_subtitle');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'apple' => [
                'state' => self::appleState(),
                'isRequested' => filled(SavedWallets::apple()['pending_key'] ?? null),
                'isOffered' => (bool) config('services.apple_wallet.offered'),
                'identifier' => config('mobile-pass.apple.type_identifier') ?: AppleCertificate::suggestedIdentifier(),
                'team' => config('mobile-pass.apple.team_identifier'),
                'expiresOn' => AppleWallet::expiresOn(),
            ],
            'google' => [
                'state' => self::googleState(),
                'isConnected' => filled(SavedWallets::google()['connected_at'] ?? null),
                'isOffered' => (bool) config('services.google_wallet.offered'),
                'issuer' => config('mobile-pass.google.issuer_id'),
                'serviceEmail' => GoogleWallet::serviceEmail(),
            ],
        ];
    }

    private static function appleState(): string
    {
        return match (true) {
            AppleWallet::hasExpired() => 'expired',
            ! AppleWallet::isConfigured() => 'off',
            AppleWallet::needsRenewal() => 'ending',
            AppleWallet::isOffered() => 'on',
            default => 'hidden',
        };
    }

    private static function googleState(): string
    {
        return match (true) {
            ! GoogleWallet::isConfigured() => 'off',
            GoogleWallet::isOffered() => 'on',
            default => 'hidden',
        };
    }

    /**
     * Shows the button to customers, or hides it. Saved cards keep getting their stamps either way.
     */
    public function offer(string $platform, bool $isOffered): void
    {
        match ($platform) {
            'apple' => SavedWallets::saveApple(['offered' => $isOffered]),
            'google' => SavedWallets::saveGoogle(['offered' => $isOffered]),
        };

        Notification::make()
            ->title($isOffered ? __('app.wallet_button_shown') : __('app.wallet_button_hidden'))
            ->success()
            ->send();
    }

    public function downloadRequestAction(): Action
    {
        return Action::make('downloadRequest')
            ->label(__('app.wallet_download_request'))
            ->action(function (): StreamedResponse {
                $file = AppleCertificate::request();

                return response()->streamDownload(function () use ($file): void {
                    echo $file;
                }, AppleCertificate::REQUEST_NAME);
            });
    }

    public function uploadCertificateAction(): Action
    {
        return Action::make('uploadCertificate')
            ->label(__('app.wallet_upload_certificate'))
            ->modalHeading(__('app.wallet_upload_certificate'))
            ->modalSubmitActionLabel(__('app.save'))
            ->modalWidth('md')
            ->schema([
                self::fileField(__('app.wallet_certificate_file'), __('app.wallet_certificate_file_help'))->required(),
            ])
            ->action(function (array $data): void {
                $this->useFile($data['file'], AppleCertificate::install(...));

                $problem = AppleWallet::problem();

                if ($problem === null) {
                    self::notify(__('app.wallet_apple_saved'), __('app.wallet_apple_saved_help'));
                } else {
                    self::warn([...$problem, 'title' => __('app.wallet_apple_saved_without_updates')]);
                }
            });
    }

    public function checkAppleAction(): Action
    {
        return Action::make('checkApple')
            ->label(__('app.wallet_check'))
            ->action(function (): void {
                $problem = AppleWallet::problem();

                $problem === null
                    ? self::notify(__('app.wallet_apple_accepts'), __('app.wallet_apple_accepts_help'))
                    : self::warn($problem);
            });
    }

    public function connectGoogleAction(): Action
    {
        $hasKey = GoogleWallet::serviceEmail() !== null;

        return Action::make('connectGoogle')
            ->label(__('app.wallet_google_connect'))
            ->modalHeading(__('app.wallet_google_connect'))
            ->modalSubmitActionLabel(__('app.save'))
            ->modalWidth('md')
            ->fillForm(fn (): array => ['issuer_id' => config('mobile-pass.google.issuer_id')])
            ->schema([
                TextInput::make('issuer_id')
                    ->label(__('app.wallet_issuer'))
                    ->helperText(__('app.wallet_issuer_help'))
                    ->placeholder('3388000000012345678')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! preg_match('/^[\d\s]{10,30}$/', Digits::latin((string) $value))) {
                            $fail(__('app.wallet_issuer_wrong'));
                        }
                    })
                    ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric', 'autocomplete' => 'off']),
                self::fileField(
                    __('app.wallet_key_file'),
                    $hasKey ? __('app.wallet_key_file_saved') : __('app.wallet_key_file_help'),
                )->required(! $hasKey),
            ])
            ->action(function (array $data): void {
                $issuerId = Digits::only($data['issuer_id']);

                filled($data['file'] ?? null)
                    ? $this->useFile($data['file'], fn (string $contents) => GoogleWallet::connect($issuerId, $contents))
                    : GoogleWallet::connect($issuerId);

                self::notify(__('app.wallet_google_saved'), __('app.wallet_google_saved_help'));
            });
    }

    public function checkGoogleAction(): Action
    {
        return Action::make('checkGoogle')
            ->label(__('app.wallet_check'))
            ->action(function (): void {
                $problem = GoogleWallet::problem();

                SavedWallets::saveGoogle(['connected_at' => $problem === null ? now()->getTimestamp() : null]);

                $problem === null
                    ? self::notify(__('app.wallet_google_accepts'), __('app.wallet_google_accepts_help'))
                    : self::warn($problem);
            });
    }

    /**
     * A sample card for the admin's own phone, before customers see the button.
     */
    public function tryCardAction(): Action
    {
        return Action::make('tryCard')
            ->label(__('app.wallet_try'))
            ->modalHeading(__('app.wallet_try'))
            ->modalWidth('sm')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('app.close'))
            ->modalContent(function (array $arguments): View {
                $url = WalletTrial::url($arguments['platform']);

                return view('filament.admin.pages.wallet-trial', [
                    'platform' => $arguments['platform'],
                    'url' => $url,
                    'qrCode' => (new QRCode)->render($url),
                ]);
            });
    }

    /**
     * Certificates and keys are read once and never stored as files.
     */
    private static function fileField(string $label, string $help): FileUpload
    {
        return FileUpload::make('file')
            ->label($label)
            ->helperText($help)
            ->storeFiles(false)
            ->maxSize(self::MAX_FILE_KILOBYTES);
    }

    /**
     * Hands over what the file says and removes the file. A refused file also leaves the form, with
     * its reason under the empty field.
     *
     * @param  Closure(string): void  $use
     */
    private function useFile(TemporaryUploadedFile $file, Closure $use): void
    {
        $contents = $file->get();
        $file->delete();

        try {
            $use($contents);
        } catch (WalletFileRefused $refused) {
            $index = array_key_last($this->mountedActions);
            $this->mountedActions[$index]['data']['file'] = [];
            // The field goes on showing the file as uploaded until the browser is told to drop it.
            $this->js("Alpine.\$data(document.querySelector('.fi-modal .filepond--root')).pond.removeFiles()");

            throw ValidationException::withMessages(["mountedActions.{$index}.data.file" => $refused->getMessage()]);
        }
    }

    private static function notify(string $title, string $body): void
    {
        Notification::make()->title($title)->body($body)->success()->send();
    }

    /**
     * What to do, in plain words, followed by the answer of the service.
     *
     * @param  array{title: string, advice: string, answer: string}  $problem
     */
    private static function warn(array $problem): void
    {
        Notification::make()
            ->title($problem['title'])
            ->body(e($problem['advice']).'<br><small dir="ltr">'.e(Str::limit($problem['answer'], 200)).'</small>')
            ->danger()
            ->persistent()
            ->send();
    }
}
