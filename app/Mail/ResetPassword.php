<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;

/**
 * The link for someone who forgot the password.
 */
class ResetPassword extends BrandedMail
{
    public function __construct(public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('app.reset_mail_subject'));
    }

    protected function heading(): string
    {
        return __('app.reset_mail_subject');
    }

    protected function lines(): array
    {
        return [__('app.reset_mail_body')];
    }

    protected function action(): array
    {
        return ['label' => __('app.reset_mail_cta'), 'url' => $this->url];
    }

    protected function footnote(): string
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return __('app.reset_mail_expiry', ['minutes' => $minutes]);
    }
}
