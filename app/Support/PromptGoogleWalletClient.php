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
    /** Somebody at the till waits for the answer. */
    private const NOTICE_SECONDS = 4;

    /**
     * Shows a message on the phone that holds this card. Google allows three a day for each card.
     *
     * @param  array<string, mixed>  $words
     * @return bool whether Google took it for a card that is on a phone
     */
    public function notify(string $cardId, array $words): bool
    {
        $endpoint = "/loyaltyObject/{$cardId}/addMessage";

        $response = $this->request()
            ->timeout(self::NOTICE_SECONDS)
            ->post($this->url($endpoint), ['message' => ['messageType' => 'TEXT_AND_NOTIFY', ...$words]]);

        if ($response->failed() && str_contains($response->body(), 'QuotaExceeded')) {
            return false;
        }

        return data_get($this->parse($response, $endpoint), 'resource.hasUsers') !== false;
    }

    protected function shouldRetry(Throwable $exception): bool
    {
        return ! str_contains($exception->getMessage(), 'timed out') && parent::shouldRetry($exception);
    }
}
