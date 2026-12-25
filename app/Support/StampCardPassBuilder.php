<?php

namespace App\Support;

use App\Models\LoyaltyCard;
use PKPass\PKPass;
use Spatie\LaravelMobilePass\Builders\Apple\StoreCardPassBuilder;
use Spatie\LaravelMobilePass\Builders\Apple\Validators\ApplePassValidator;
use Spatie\LaravelMobilePass\Builders\Apple\Validators\StoreCardApplePassValidator;
use Spatie\LaravelMobilePass\Enums\BarcodeType;
use Spatie\LaravelMobilePass\Models\MobilePass;

/**
 * A loyalty card as Apple Wallet shows it. Its own words are Arabic and come with an English
 * translation, so each phone shows its own language, whoever gave the last stamp.
 */
class StampCardPassBuilder extends StoreCardPassBuilder
{
    private const LANGUAGES = ['ar', 'en'];

    /** Every text of ours on the card, by its key in the language files. */
    private const WORDS = [
        'stamps', 'reward', 'rewards_available', 'name', 'terms', 'card_page',
        'wallet_stamps_change', 'wallet_rewards_change', 'wallet_order', 'wallet_order_change',
    ];

    /** Apple's sizes in points. Phones ask for two or three times as many. */
    private const ICON = 29;

    private const LOGO = 50;

    private const STAMPS = [375, 144];

    protected LoyaltyCard $card;

    /**
     * Fills in the whole card as it is now, for a new pass or for one that is already on a phone.
     */
    public static function forCard(LoyaltyCard $card, ?MobilePass $pass = null): static
    {
        $program = $card->loyaltyProgram;

        $builder = (new static(model: $pass))
            ->setOrganizationName($program->merchant->name)
            ->setLogoText($program->merchant->name)
            ->setDescription($program->name)
            ->setBackgroundColor($program->background_color)
            ->setForegroundColor(Contrast::readable($program->foreground_color, $program->background_color))
            ->setLabelColor(Contrast::readable($program->label_color, $program->background_color))
            ->setBarcode(BarcodeType::Qr, $card->code, altText: $card->code)
            ->setSharingProhibited(true)
            ->setDownloadName('card')
            ->addHeaderField('stamps', $card->progress(), self::word('stamps'), self::word('wallet_stamps_change'))
            ->addSecondaryField('reward', $program->reward_label, self::word('reward'))
            ->addSecondaryField('rewards', (string) $card->rewards_available, self::word('rewards_available'), self::word('wallet_rewards_change'))
            ->addBackField('name', $card->customer->name, self::word('name'));

        // The field is always there, because Wallet only announces a value that changes.
        if ($card->exists && $program->merchant->hasFeature('order_queue')) {
            $order = $card->readyOrder();
            $builder->addBackField('order', (string) ($order?->number ?? '—'), self::word('wallet_order'), $order ? self::word('wallet_order_change') : null);
        }

        if (filled($program->terms)) {
            $builder->addBackField('terms', $program->terms, self::word('terms'));
        }

        if ($card->exists) {
            $builder->addBackField('page', SiteAddress::inMessages(fn (): string => route('cards.show', $card)), self::word('card_page'));
        }

        $builder->card = $card;

        return $builder;
    }

    public static function hydrate(MobilePass $model): static
    {
        $builder = parent::hydrate($model);
        $builder->card = $model->model;

        return $builder;
    }

    /**
     * The package leaves out the two values that cancel a card on the phone, so they are added.
     */
    protected static function validator(): ApplePassValidator
    {
        return new class extends StoreCardApplePassValidator
        {
            protected function rules(): array
            {
                return [...parent::rules(), 'voided' => ['boolean'], 'expirationDate' => ['string']];
            }
        };
    }

    /**
     * A sample card is not kept, so there is nothing its phone could ask for later.
     */
    protected function compileWebServiceCredentials(): array
    {
        return $this->card->exists ? parent::compileWebServiceCredentials() : [];
    }

    protected function addImagesToFile(PKPass $pkPass): PKPass
    {
        $pkPass->setWwdrCertificatePath(config('services.apple_wallet.authority_path'));

        foreach (['' => 1, '@2x' => 2, '@3x' => 3] as $size => $scale) {
            if (CardPicture::isPossible()) {
                $this->draw($pkPass, $size, $scale);
            } else {
                $pkPass->addFile(resource_path("wallet/icon{$size}.png"), "icon{$size}.png");
            }
        }

        return $pkPass;
    }

    private function draw(PKPass $pkPass, string $size, int $scale): void
    {
        $program = $this->card->loyaltyProgram;
        $logo = $program->merchant->logoFile();

        $pkPass->addFileContent(CardPicture::logo($program->look(), $logo, self::ICON * $scale), "icon{$size}.png");
        $pkPass->addFileContent(CardPicture::logo($program->look(), $logo, self::LOGO * $scale, isRounded: true), "logo{$size}.png");

        foreach (self::LANGUAGES as $language) {
            $stamps = CardPicture::stamps(
                $program->look(),
                $this->card->stamps,
                $program->stamps_required,
                self::STAMPS[0] * $scale,
                self::STAMPS[1] * $scale,
                fromRight: $language === 'ar',
            );

            $pkPass->addLocaleFileContent($language, $stamps, "strip{$size}.png");
        }
    }

    /**
     * Apple asks for UTF-16 when words are not in English, and the package writes UTF-8.
     */
    protected function addLocaleDataToPass(PKPass $pkPass): void
    {
        foreach (self::LANGUAGES as $language) {
            $lines = array_map(
                fn (string $word): string => sprintf('"%s" = "%s";', self::word($word), self::word($word, $language)),
                self::WORDS,
            );

            $pkPass->addLocaleFileContent(
                $language,
                mb_convert_encoding("\u{FEFF}".implode("\n", $lines), 'UTF-16LE', 'UTF-8'),
                'pass.strings',
            );
        }
    }

    /**
     * One of our texts, with Apple's mark for the place of a new value.
     */
    private static function word(string $key, string $language = 'ar'): string
    {
        return str_replace(':value', '%@', __('app.'.$key, locale: $language));
    }
}
