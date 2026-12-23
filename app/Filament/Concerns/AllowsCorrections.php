<?php

namespace App\Filament\Concerns;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;

/**
 * Filament allows two presses of the button a minute and counts the ones with mistakes too,
 * so a person who corrects a form twice is locked out. Here the form is checked first, within
 * a wider limit of its own, and only a form without mistakes counts as an attempt.
 */
trait AllowsCorrections
{
    protected function isFormCorrect(): bool
    {
        try {
            $this->rateLimit(10, method: 'isFormCorrect');
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return false;
        }

        $this->form->validate();

        return true;
    }
}
