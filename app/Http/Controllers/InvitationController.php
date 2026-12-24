<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Models\Invitation;
use App\Models\Merchant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Accepts a team invitation from the link in the email. A new person sets their
 * own name and password; someone who already has an account signs in, then joins.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $invitation = $this->usable($token);
        $visitor = $request->user();

        return view('invitations.accept', [
            'invitation' => $invitation,
            'token' => $token,
            'hasAccount' => User::query()->where('email', $invitation->email)->exists(),
            'isSignedIn' => $visitor?->email === $invitation->email,
            'otherAccount' => $visitor?->email === $invitation->email ? null : $visitor?->email,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->usable($token);
        $account = User::query()->where('email', $invitation->email)->first();
        $isNew = $account === null;

        if (! $isNew && ! $account->is($request->user())) {
            return $this->toSignIn($request, $token);
        }

        $data = $isNew
            ? $request->validate([
                'name' => ['required', 'string', 'max:60'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ], ['password.confirmed' => __('app.passwords_differ')], ['name' => __('app.your_name')])
            : [];

        $user = DB::transaction(function () use ($invitation, $account, $data): ?User {
            // Of two presses on the button, the second waits here until the first is done.
            if (! Invitation::query()->lockForUpdate()->find($invitation->id)?->isUsable()) {
                return null;
            }

            $user = $account ?? User::create([...$data, 'email' => $invitation->email]);

            // Someone already in the team keeps the role they have.
            if (! $invitation->merchant->users()->whereKey($user->id)->exists()) {
                $invitation->merchant->users()->attach($user, ['role' => $invitation->role->value]);
            }

            $invitation->update(['accepted_at' => now()]);

            return $user;
        });

        if ($user === null) {
            return redirect()->route('invitations.show', $token);
        }

        if ($isNew) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        Notification::make()
            ->title(__('app.invite_joined', ['shop' => $invitation->merchant->name]))
            ->success()
            ->send();

        return $this->toShop($invitation->merchant);
    }

    /**
     * The link proves access to the mailbox, not to the account: anybody could have signed up
     * with this email earlier. So an account joins only after its own password is given.
     */
    private function toSignIn(Request $request, string $token): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->setIntendedUrl(route('invitations.show', $token))
            ->to(Filament::getPanel('merchant')->getLoginUrl());
    }

    private function toShop(Merchant $shop): RedirectResponse
    {
        return redirect()->to(Dashboard::getUrl(panel: 'merchant', tenant: $shop));
    }

    protected function usable(string $token): Invitation
    {
        $invitation = Invitation::findByToken($token);

        // People keep the email, and its button is how some of them come back.
        if ($invitation?->accepted_at !== null && $invitation->merchant->users()->where('email', $invitation->email)->exists()) {
            throw new HttpResponseException($this->toShop($invitation->merchant));
        }

        if ($invitation === null || ! $invitation->isUsable()) {
            $this->close(404, __('app.invite_not_valid'));
        }

        if (! $invitation->merchant->isOperational()) {
            $this->close(403, __('app.invite_shop_stopped'));
        }

        return $invitation;
    }

    /**
     * Ends the request with a page that says why the invitation does not work.
     */
    private function close(int $status, string $reason): never
    {
        throw new HttpResponseException(response()->view('invitations.closed', ['reason' => $reason], $status));
    }
}
