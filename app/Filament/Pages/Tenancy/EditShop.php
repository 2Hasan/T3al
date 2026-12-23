<?php

namespace App\Filament\Pages\Tenancy;

use App\Filament\Concerns\InteractsWithShop;
use App\Models\Merchant;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * The shop's own details: name, logo, and the link of the counter screen.
 */
class EditShop extends EditTenantProfile
{
    use InteractsWithShop;

    public static function getLabel(): string
    {
        return __('app.shop_settings');
    }

    public function getSubheading(): string
    {
        return __('app.shop_settings_subtitle');
    }

    public static function canView(Model $tenant): bool
    {
        return $tenant instanceof Merchant && static::isOwner();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('app.shop_identity'))
                ->description(__('app.shop_identity_help'))
                ->columns(['default' => 1, 'sm' => 4])
                ->schema([
                    FileUpload::make('logo_path')
                        ->label(__('app.logo'))
                        ->helperText(__('app.logo_help'))
                        ->placeholder(__('app.choose_picture'))
                        ->disk('local')
                        ->directory(Merchant::LOGO_FOLDER)
                        // The browser sends the path back, so only this shop's own logo is accepted.
                        ->preventFilePathTampering()
                        ->visibility('private')
                        ->avatar()
                        ->panelLayout('integrated')
                        ->panelAspectRatio('1:1')
                        // SVG files can carry scripts, so only picture formats are accepted.
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        ->maxSize(2048)
                        ->validationMessages([
                            'mimetypes' => __('app.logo_wrong_type'),
                            'max' => __('app.logo_too_large'),
                        ]),
                    TextInput::make('name')
                        ->label(__('app.shop_name'))
                        ->helperText(__('app.shop_name_help'))
                        ->required()
                        ->maxLength(60)
                        ->columnSpan(['default' => 1, 'sm' => 3]),
                ]),
            Section::make(__('app.order_display'))
                ->description(__('app.order_display_help'))
                ->visible(fn (): bool => static::shopHas('order_queue'))
                ->headerActions([$this->renewDisplayLinkAction()])
                ->schema([
                    View::make('filament.forms.copy-link')
                        ->viewData(fn (): array => ['url' => static::shop()->displayUrl(), 'openLabel' => __('app.open_screen')]),
                ]),
        ]);
    }

    public function renewDisplayLinkAction(): Action
    {
        return Action::make('renewDisplayLink')
            ->label(__('app.renew_display_link'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(__('app.renew_display_link_help'))
            ->modalSubmitActionLabel(__('app.renew_display_link'))
            ->action(function (): void {
                abort_unless(static::canView(static::shop()), 403);

                static::shop()->renewDisplayToken();

                Notification::make()->title(__('app.display_link_renewed'))->success()->send();
            });
    }

    /**
     * Only the fields on the form go to the browser, not the shop's billing details.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['name' => $data['name'], 'logo_path' => $data['logo_path'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $previousLogo = $record->logo_path;

        $record->update(['name' => $data['name'], 'logo_path' => $data['logo_path'] ?? null]);

        if ($previousLogo !== null && $previousLogo !== $record->logo_path) {
            Storage::disk('local')->delete($previousLogo);
        }

        return $record;
    }

    protected function getSavedNotificationTitle(): string
    {
        return __('app.saved');
    }
}
