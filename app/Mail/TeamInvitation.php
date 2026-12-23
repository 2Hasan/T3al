<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Invites someone to a shop's team, with a link to set a password.
 */
class TeamInvitation extends BrandedMail
{
    public function __construct(
        public Invitation $invitation,
        public string $acceptUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('app.invite_mail_subject', ['shop' => $this->invitation->merchant->name]));
    }

    protected function heading(): string
    {
        return __('app.invite_mail_heading', ['shop' => $this->invitation->merchant->name]);
    }

    protected function lines(): array
    {
        return [__('app.invite_mail_body', [
            'inviter' => $this->invitation->inviter?->name ?? $this->invitation->merchant->name,
            'shop' => $this->invitation->merchant->name,
        ])];
    }

    protected function action(): array
    {
        return ['label' => __('app.invite_mail_cta'), 'url' => $this->acceptUrl];
    }

    protected function footnote(): string
    {
        return trans_choice('app.invite_mail_expiry', Invitation::VALID_DAYS, ['count' => Invitation::VALID_DAYS]);
    }
}
