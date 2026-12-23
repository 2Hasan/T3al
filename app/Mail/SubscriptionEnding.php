<?php

namespace App\Mail;

use App\Enums\MerchantStatus;
use App\Models\Merchant;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Reminds the owner that the trial or the paid period is about to end.
 */
class SubscriptionEnding extends BrandedMail
{
    public function __construct(public Merchant $shop, public int $days, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->shop->name.' · '.$this->heading());
    }

    protected function heading(): string
    {
        $key = $this->shop->status === MerchantStatus::Trial ? 'app.notice_trial_ends' : 'app.notice_period_ends';

        return trans_choice($key, $this->days, ['count' => $this->days]);
    }

    protected function lines(): array
    {
        return [
            __('app.ending_mail_body', ['shop' => $this->shop->name]),
            __('app.ending_mail_data'),
        ];
    }

    protected function action(): array
    {
        return ['label' => __('app.ending_mail_cta'), 'url' => $this->url];
    }
}
