<?php

namespace App\Providers;

use App\Mail\ResetPassword as ResetPasswordMail;
use App\Models\User;
use App\Support\Digits;
use App\Support\MailSettings;
use App\Support\PromptGoogleWalletClient;
use App\Support\SiteAddress;
use App\Support\WalletSettings;
use Filament\Actions\Action;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Livewire\Notifications;
use Filament\Resources\Resource;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\LaravelMobilePass\Support\Google\GoogleWalletClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Somebody is waiting for this email, so it is sent at once instead of joining the queue.
        $this->app->resolving(
            ResetPassword::class,
            fn (ResetPassword $notification): ResetPassword => $notification->onConnection('sync'),
        );

        $this->app->bind(GoogleWalletClient::class, PromptGoogleWalletClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The config cache is a plain file. What the admin panel saves stays in the database, where it
        // is encrypted, and is read again on every visit.
        if (! $this->app->runningConsoleCommand('config:cache', 'optimize')) {
            MailSettings::apply();
            WalletSettings::apply();
        }

        // Somebody is usually waiting, and a small server has few hands, so another company that does
        // not answer is given up on after a few seconds.
        Http::globalOptions(['connect_timeout' => 3, 'timeout' => 8]);

        ResetPassword::toMailUsing(
            fn (User $user, string $token): ResetPasswordMail => (new ResetPasswordMail(
                SiteAddress::inMessages(fn (): string => Filament::getPanel('merchant')->getResetPasswordUrl($token, $user)),
            ))->to($user->email),
        );

        // English labels are written as sentences, so Filament must not capitalise every word.
        Resource::titleCaseModelLabel(false);

        // Every table prints dates, numbers and its filter button the same way.
        Table::configureUsing(fn (Table $table): Table => $table
            ->defaultIsoDateDisplayFormat('D MMM YYYY')
            ->defaultIsoDateTimeDisplayFormat(__('app.date_time_format'))
            ->defaultNumberLocale('en')
            // The search box already shows what was searched for.
            ->hiddenFilterIndicators(fn (Table $table): bool => ! $table->isFiltered())
            ->filtersTriggerAction(fn (Action $action): Action => $action->button()->color('gray')));

        // A mistake disappears once its field changes, instead of staying until the next save.
        Livewire::listen('update', function (Component $component, string $path): void {
            $component->resetErrorBag([$path, Str::beforeLast($path, '.')]);
        });

        // Messages appear in the middle, away from the page's buttons.
        Notifications::alignment(Alignment::Center);

        // On an English page a shop still types Arabic names, so each value picks its own direction.
        $direction = fn (): array => app()->getLocale() === 'ar' ? [] : ['dir' => 'auto'];
        // Spaces around what is typed are dropped, except in a password, where they count.
        TextInput::configureUsing(fn (TextInput $input): TextInput => $input
            ->extraInputAttributes($direction)
            ->trim(fn (TextInput $component): bool => ! $component->isPassword()));
        Textarea::configureUsing(fn (Textarea $input): Textarea => $input->extraInputAttributes($direction)->trim());

        // Phone numbers may be typed on an Arabic keyboard, and emails with capital letters.
        $clean = fn (TextInput $component, mixed $state): mixed => match (true) {
            ! is_string($state) => $state,
            $component->isTel() => Digits::latin($state),
            $component->isEmail() => Str::lower($state),
            default => $state,
        };
        TextInput::configureUsing(fn (TextInput $input): TextInput => $input
            ->mutateStateForValidationUsing($clean)
            ->mutateDehydratedStateUsing($clean));

        // Counted for each page by itself, because everyone inside a shop shares one internet address.
        RateLimiter::for('public-pages', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip().'|'.$request->path()));

        // Google fetches the wallet pictures of all shops from a few internet addresses.
        RateLimiter::for('wallet-pictures', fn (Request $request): Limit => Limit::perMinute(600)->by($request->ip()));
    }
}
