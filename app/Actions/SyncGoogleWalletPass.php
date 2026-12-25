<?php

namespace App\Actions;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Order;
use App\Support\Brand;
use App\Support\CardPicture;
use App\Support\GoogleWallet;
use App\Support\SiteAddress;
use Spatie\LaravelMobilePass\Builders\Google\Entities\LocalizedString;
use Spatie\LaravelMobilePass\Builders\Google\LoyaltyPassClass;
use Spatie\LaravelMobilePass\Enums\PassType;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Spatie\LaravelMobilePass\Support\Google\GoogleCredentials;
use Spatie\LaravelMobilePass\Support\Google\GoogleWalletClient;

/**
 * Keeps the Google Wallet copy of a loyalty card in step with the card itself. Google splits a
 * card in two: one "class" per loyalty program (name, logo, colour) and one "object" per customer
 * card (balance, barcode).
 */
class SyncGoogleWalletPass
{
    public function __construct(private GoogleWalletClient $google) {}

    /**
     * The pass for a customer who adds the card to their phone. It is made the first time.
     */
    public function create(LoyaltyCard $card): MobilePass
    {
        $existingPass = $card->walletPass(Platform::Google);

        if ($existingPass !== null) {
            return $existingPass;
        }

        if ($card->loyaltyProgram->google_class_synced_at === null) {
            $this->syncClass($card->loyaltyProgram);
        }

        $object = $this->object($card);
        $this->google->insertObject('loyaltyObject', $object['id'], $object);

        $pass = new MobilePass([
            'pass_serial' => $object['id'],
            'type' => PassType::StoreCard->value,
            'platform' => Platform::Google,
            'builder_name' => 'loyalty',
            'content' => [
                'googleClassType' => 'loyaltyClass',
                'googleObjectId' => $object['id'],
                'googleClassId' => $object['classId'],
                'googleObjectPayload' => $object,
            ],
            'images' => [],
        ]);

        // A sample card is only added to a phone, so there is nothing to keep.
        if ($card->exists) {
            $card->attachMobilePass($pass);
        }

        return $pass;
    }

    /**
     * Brings the pass up to date, if the customer has one. Google is told when something on it
     * changed.
     */
    public function refresh(LoyaltyCard $card): void
    {
        $pass = $card->walletPass(Platform::Google);

        $pass?->update(['content' => [
            ...$pass->content,
            'googleObjectPayload' => $this->object($card),
            'googleNotice' => $this->notice($card, $pass->content['googleObjectPayload']),
        ]]);
    }

    /**
     * What the phone says when the card got a stamp or a reward. Other changes are silent, because
     * Google allows only three notices a day for each card.
     *
     * @param  array<string, mixed>  $previous
     * @return array<string, mixed>|null
     */
    private function notice(LoyaltyCard $card, array $previous): ?array
    {
        $rewards = $card->rewards_available <=> (int) $previous['secondaryLoyaltyPoints']['balance']['string'];
        $hasNewStamps = $card->stamps > (int) $previous['loyaltyPoints']['balance']['string'];

        $words = match (true) {
            $rewards > 0 => [
                ...$this->both('header', 'card_reward_ready'),
                ...$this->both('body', 'you_have_rewards_text', ['reward' => $card->loyaltyProgram->reward_label]),
            ],
            $rewards === 0 && $hasNewStamps => [
                ...$this->both('header', 'wallet_stamps_change', ['value' => $card->progress()]),
                ...$this->both('body', 'card_stamps_left', ['count' => $card->stampsRemaining()]),
            ],
            default => null,
        };

        return $words === null ? null : ['id' => 'balance', ...$words];
    }

    /**
     * What the phone says when an order is ready.
     *
     * @return array<string, mixed>
     */
    public function orderNotice(Order $order): array
    {
        return [
            'id' => 'order-'.$order->id,
            ...$this->both('header', 'push_ready_title', ['number' => $order->number]),
            ...$this->both('body', 'push_ready_body', ['shop' => $order->merchant->name]),
        ];
    }

    /**
     * Empties the card that Google keeps, when the customer's data is deleted. Google has no way to
     * remove a card. The queue does it, and tries again if Google is down.
     */
    public function forget(MobilePass $pass): void
    {
        if (! GoogleWallet::isConfigured()) {
            return;
        }

        $card = $pass->content['googleObjectPayload'];
        $emptyCard = [
            ...array_fill_keys(array_keys($card), null),
            'id' => $card['id'],
            'classId' => $card['classId'],
            'state' => 'EXPIRED',
        ];

        dispatch(static fn () => app(GoogleWalletClient::class)->patchObject('loyaltyObject', $emptyCard['id'], $emptyCard))->afterCommit();
    }

    /**
     * Sends the design of a program to Google, which shows it on every card of the program.
     */
    public function syncClass(LoyaltyProgram $program): void
    {
        // Until Google has it, the next card or stamp tries again.
        $this->markSynced($program, false);

        LoyaltyPassClass::make($program->googleClassSuffix())
            ->setIssuerName($program->merchant->name)
            ->setProgramName($program->name, 'ar')
            ->setProgramLogoUrl(CardPicture::isPossible()
                ? CardPicture::logoUrl($program)
                : SiteAddress::inMessages(fn (): string => Brand::picture('wallet/logo.png')))
            ->setAccountNameLabel($this->words('name'))
            ->setAccountIdLabel($this->words('card_number'))
            ->setBackgroundColor($program->background_color)
            ->save();

        $this->markSynced($program, true);
    }

    private function markSynced(LoyaltyProgram $program, bool $isSynced): void
    {
        $program->google_class_synced_at = $isSynced ? now() : null;

        if ($program->exists) {
            LoyaltyProgram::withoutTimestamps(fn () => $program->saveQuietly());
        }
    }

    /**
     * Everything Google shows for this customer.
     *
     * @return array<string, mixed>
     */
    private function object(LoyaltyCard $card): array
    {
        $program = $card->loyaltyProgram;

        $object = [
            'id' => GoogleCredentials::issuerId().'.'.app()->environment().'-card-'.$card->code,
            'classId' => GoogleCredentials::issuerId().'.'.$program->googleClassSuffix(),
            'state' => 'ACTIVE',
            'accountId' => $card->code,
            'accountName' => $card->customer->name,
            // The last notice also stands on the card, and leaves it with the next change.
            'messages' => [],
            'barcode' => ['type' => 'QR_CODE', 'value' => $card->code, 'alternateText' => $card->code],
            'loyaltyPoints' => [
                ...$this->both('label', 'stamps'),
                'balance' => ['string' => $card->progress()],
            ],
            'secondaryLoyaltyPoints' => [
                ...$this->both('label', 'rewards_available'),
                'balance' => ['string' => (string) $card->rewards_available],
            ],
            'textModulesData' => [
                ['id' => 'reward', ...$this->both('header', 'reward'), 'body' => $program->reward_label],
            ],
        ];

        if (filled($program->terms)) {
            $object['textModulesData'][] = ['id' => 'terms', ...$this->both('header', 'terms'), 'body' => $program->terms];
        }

        if ($card->exists) {
            $object['linksModuleData'] = ['uris' => [[
                'id' => 'page',
                'uri' => SiteAddress::inMessages(fn (): string => route('cards.show', $card)),
                ...$this->both('description', 'card_page'),
            ]]];
        }

        if (CardPicture::isPossible()) {
            $object['heroImage'] = [
                'sourceUri' => ['uri' => CardPicture::stampsUrl($card)],
                'contentDescription' => $this->words('stamps_of', ['count' => $card->stamps, 'total' => $program->stamps_required])->toArray(),
            ];
        }

        return $object;
    }

    /**
     * One of our texts under the two names Google has for it: plain, and with its translation.
     *
     * @param  array<string, int|string>  $values
     * @return array<string, mixed>
     */
    private function both(string $name, string $text, array $values = []): array
    {
        return [$name => $this->word($text, $values, 'ar'), 'localized'.ucfirst($name) => $this->words($text, $values)->toArray()];
    }

    /**
     * One of our texts in Arabic and English, so each phone shows its own language.
     *
     * @param  array<string, int|string>  $values
     */
    private function words(string $text, array $values = []): LocalizedString
    {
        return LocalizedString::of($this->word($text, $values, 'ar'), 'ar')
            ->addTranslation('en', $this->word($text, $values, 'en'));
    }

    /**
     * @param  array<string, int|string>  $values
     */
    private function word(string $text, array $values, string $language): string
    {
        return trans_choice('app.'.$text, $values['count'] ?? 1, $values, $language);
    }
}
