<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;

/**
 * Proves that the email settings in the admin panel work.
 */
class TestMessage extends BrandedMail
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('app.mail_test_subject'));
    }

    protected function heading(): string
    {
        return __('app.mail_test_subject');
    }

    protected function lines(): array
    {
        return [__('app.mail_test_body')];
    }
}
