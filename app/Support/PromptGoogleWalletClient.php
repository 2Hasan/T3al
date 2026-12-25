<?php

namespace App\Support;

use Spatie\LaravelMobilePass\Support\Google\GoogleWalletClient;
use Throwable;

/**
 * Adds to the package's client the messages that Android shows as a notification.
 *
 * Asks Google again after an error, as the package does, but not when Google does not answer at
 * all. The customer is waiting for the card then, and two more tries would take as long again.
 */
class PromptGoogleWalletClient extends GoogleWalletClient
{
    /**
     * @param  array<string, mixed>  $message
     */
    public function addMessage(string $resource, string $id, array $message): void
    {
        $endpoint = "/{$resource}/{$id}/addMessage";

        $this->parse($this->request()->post($this->url($endpoint), ['message' => $message]), $endpoint);
    }

    protected function shouldRetry(Throwable $exception): bool
    {
        return ! str_contains($exception->getMessage(), 'timed out') && parent::shouldRetry($exception);
    }
}
