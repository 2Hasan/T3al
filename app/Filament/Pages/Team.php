<?php

namespace App\Filament\Pages;

use App\Enums\MerchantRole;
use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Mail\TeamInvitation;
use App\Models\Invitation;
use App\Models\Merchant;
use App\Models\User;
use App\Support\MailSettings;
use App\Support\SiteAddress;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;
use UnitEnum;

/**
 * Team management for the shop owner: invite staff by email, see who has access, resend or
 * cancel pending invitations, and remove a staff member.
 */
class Team extends Page
{
    use InteractsWithShop;

    /** Invitations a person can send per day, so the platform's email cannot be used for spam. */
    public const INVITES_PER_DAY = 20;

    protected string $view = 'filament.pages.team';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Shop;

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        $shop = Filament::getTenant();

        return $shop instanceof Merchant && $shop->isOperational() && static::isOwner();
    }

    public static function getNavigationLabel(): string
    {
        return __('app.team');
    }

    public function getTitle(): string
    {
        return __('app.team');
    }

    public function getSubheading(): string
    {
        return __('app.team_subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [$this->inviteAction()];
    }

    public function inviteAction(): Action
    {
        return Action::make('invite')
            ->label(__('app.team_invite'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalHeading(__('app.team_invite_heading'))
            ->modalDescription(__('app.team_invite_help'))
            ->modalSubmitActionLabel(__('app.team_send_invite'))
            ->modalWidth('md')
            ->schema([
                TextInput::make('email')
                    ->label(__('app.team_email'))
                    ->email()
                    ->required()
                    ->maxLength(190)
                    ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']),
            ])
            ->action(function (array $data): void {
                abort_unless(static::canAccess(), 403);

                $this->sendInvitation($data['email']);
            });
    }

    public function resend(int $invitationId): void
    {
        abort_unless(static::canAccess(), 403);

        $invitation = $this->pending()->find($invitationId);

        if ($invitation !== null) {
            $this->sendInvitation($invitation->email);
        }
    }

    public function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label(__('app.team_revoke'))
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalHeading(__('app.team_revoke_heading'))
            ->modalDescription(fn (array $arguments): string => __('app.team_revoke_help', ['email' => $this->pending()->find($arguments['invitation'])?->email ?? '']))
            ->modalSubmitActionLabel(__('app.team_revoke'))
            ->modalCancelActionLabel(__('app.team_keep_invite'))
            ->action(fn (array $arguments) => $this->revoke((int) $arguments['invitation']));
    }

    public function revoke(int $invitationId): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->pending()->whereKey($invitationId)->delete() > 0) {
            Notification::make()->title(__('app.team_invite_revoked'))->success()->send();
        }
    }

    public function removeAction(): Action
    {
        return Action::make('remove')
            ->label(__('app.team_remove'))
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => __('app.team_remove_heading', [
                'name' => static::shop()->users()->find($arguments['member'])?->name ?? '',
            ]))
            ->modalDescription(__('app.team_remove_help'))
            ->modalSubmitActionLabel(__('app.team_remove'))
            ->action(fn (array $arguments) => $this->removeMember((int) $arguments['member']));
    }

    public function removeMember(int $userId): void
    {
        abort_unless(static::canAccess(), 403);

        $shop = static::shop();
        $member = $shop->users()->whereKey($userId)->first();

        // Owners are not removed here. Only staff can be taken off the team.
        if ($member === null || $member->is(static::staff()) || $shop->roleOf($member) === MerchantRole::Owner) {
            return;
        }

        $shop->users()->detach($member->id);

        Notification::make()->title(__('app.team_member_removed'))->success()->send();
    }

    /**
     * @return array<int, array{id: int, name: string, email: string, role: string, is_me: bool, can_remove: bool}>
     */
    public function members(): array
    {
        return static::shop()->users()->orderByPivot('role')->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => MerchantRole::from($user->pivot->role)->label(),
                'is_me' => $user->is(static::staff()),
                'can_remove' => $user->pivot->role === MerchantRole::Staff->value,
            ])
            ->all();
    }

    /**
     * @return Collection<int, Invitation>
     */
    public function pendingInvitations(): Collection
    {
        return $this->pending()->latest('id')->get();
    }

    /**
     * @return Builder<Invitation>
     */
    protected function pending(): Builder
    {
        return Invitation::query()
            ->where('merchant_id', static::shop()->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now());
    }

    protected function sendInvitation(string $email): void
    {
        $shop = static::shop();

        if (! MailSettings::isConfigured()) {
            Notification::make()
                ->title(__('app.team_mail_not_configured'))
                ->body(__('app.contact_platform_admin'))
                ->danger()
                ->send();

            return;
        }

        if ($shop->users()->where('email', $email)->exists()) {
            Notification::make()->title(__('app.team_already_member'))->warning()->send();

            return;
        }

        // Counted for the person, because one account can open many shops.
        $limitKey = 'team-invites:'.static::staff()->id;

        if (RateLimiter::tooManyAttempts($limitKey, self::INVITES_PER_DAY)) {
            Notification::make()->title(__('app.team_invite_limit', ['max' => self::INVITES_PER_DAY]))->warning()->send();

            return;
        }

        RateLimiter::hit($limitKey, 86400);

        $token = Invitation::issue($shop, $email, MerchantRole::Staff, static::staff());
        $invitation = Invitation::findByToken($token);

        try {
            Mail::to($email)->send(new TeamInvitation(
                $invitation,
                SiteAddress::inMessages(fn (): string => route('invitations.show', $token)),
            ));

            Notification::make()->title(__('app.team_invite_sent', ['email' => $email]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title(__('app.team_invite_failed'))
                ->body(__('app.contact_platform_admin'))
                ->danger()
                ->send();

            report($e);
        }
    }
}
