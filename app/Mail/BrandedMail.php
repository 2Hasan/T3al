<?php

namespace App\Mail;

use App\Support\Brand;
use App\Support\SiteAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Queue\SerializesModels;

/**
 * Every email T3al sends uses one layout: a heading, a few lines and at most one button.
 */
abstract class BrandedMail extends Mailable
{
    use Queueable, SerializesModels;

    abstract protected function heading(): string;

    /**
     * @return array<int, string>
     */
    abstract protected function lines(): array;

    /**
     * @return array{label: string, url: string}|null
     */
    protected function action(): ?array
    {
        return null;
    }

    /**
     * A quieter line under the button, such as how long the link works.
     */
    protected function footnote(): ?string
    {
        return null;
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.message',
            text: 'emails.message-text',
            with: [
                'logo' => SiteAddress::inMessages(fn (): string => Brand::picture('icons/icon-192.png')),
                'heading' => $this->heading(),
                'lines' => $this->lines(),
                'action' => $this->action(),
                'footnote' => $this->footnote(),
            ],
        );
    }
}
