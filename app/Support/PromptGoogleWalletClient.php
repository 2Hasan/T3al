<?php

namespace App\Support;

use Spatie\LaravelMobilePass\Support\Google\GoogleWalletClient;
use Throwable;

/**
 * Asks Google again after an error, as the package does, but not when Google does not answer at
 * all. The customer is waiting for the card then, and two more tries would take as long again.
 */
class PromptGoogleWalletClient extends GoogleWalletClient
{
    protected function shouldRetry(Throwable $exception): bool
    {
        return ! str_contains($exception->getMessage(), 'timed out') && parent::shouldRetry($exception);
    }
}
