<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Models\Invitation;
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
 * own name and password; someone who already has an account joins and signs in.
 */
class InvitationController extends Controller
{
    public function show(string $token): View
    {
        $invitation = $this->usable($token);

        return view('invitations.accept', [
            'invitation' => $invitation,
            'token' => $token,
            'hasAccount' => User::query()->where('email', $invitation->email)->exists(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->usable($token);
        $user = User::query()->where('email', $invitation->email)->first();
        $isNew = $user === null;

        $data = $isNew
            ? $request->validate([
                'name' => ['required', 'string', 'max:60'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ], ['password.confirmed' => __('app.passwords_differ')], ['name' => __('app.your_name')])
            : [];

        $user = DB::transaction(function () use ($invitation, $user, $data): User {
            $user ??= User::create([...$data, 'email' => $invitation->email]);

            // Someone already in the team keeps the role they have.
            if (! $invitation->merchant->users()->whereKey($user->id)->exists()) {
                $invitation->merchant->users()->attach($user, ['role' => $invitation->role->value]);
            }

            $invitation->update(['accepted_at' => now()]);

            return $user;
        });

        // The link proves access to the mailbox, not to an account that has its own password.
        if ($isNew) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        Notification::make()
            ->title(__('app.invite_joined', ['shop' => $invitation->merchant->name]))
            ->success()
            ->send();

        return Auth::id() === $user->id
            ? redirect()->to(Dashboard::getUrl(panel: 'merchant', tenant: $invitation->merchant))
            : redirect()->to(Filament::getPanel('merchant')->getLoginUrl());
    }

    protected function usable(string $token): Invitation
    {
        $invitation = Invitation::findByToken($token);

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
