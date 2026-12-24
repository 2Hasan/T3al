<?php

namespace Tests\Feature;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Support\CardPicture;
use App\Support\StampIcon;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The pictures inside wallet cards: the row of stamps and the shop's logo.
 */
class CardPictureTest extends TestCase
{
    use RefreshDatabase;

    private const LOOK = ['background' => '#112233', 'foreground' => '#FFCC00', 'label' => '#FFFFFF', 'icon' => 'coffee'];

    private function colourAt(GdImage $picture, int $x, int $y): string
    {
        $colour = imagecolorsforindex($picture, imagecolorat($picture, $x, $y));

        return sprintf('#%02X%02X%02X', $colour['red'], $colour['green'], $colour['blue']);
    }

    /**
     * How many stamps are filled, counted along a line through the middle of the top row.
     */
    private function filledStamps(GdImage $picture): int
    {
        $filled = 0;
        $wasFilled = false;

        // A line near the top of the stamps crosses their colour but not the drawing inside them.
        for ($y = 0; $y < imagesy($picture) && $filled === 0; $y++) {
            for ($x = 0; $x < imagesx($picture); $x++) {
                $isFilled = $this->colourAt($picture, $x, $y) === self::LOOK['foreground'];
                $filled += $isFilled && ! $wasFilled ? 1 : 0;
                $wasFilled = $isFilled;
            }
        }

        return $filled;
    }

    public function test_the_picture_fills_as_many_stamps_as_the_card_has(): void
    {
        foreach ([0, 1, 3, 5] as $stamps) {
            $picture = imagecreatefromstring(CardPicture::stamps(self::LOOK, $stamps, 5, 750, 288));

            $this->assertSame($stamps, $this->filledStamps($picture));
        }
    }

    public function test_the_first_stamp_is_on_the_right_in_arabic_and_on_the_left_in_english(): void
    {
        $arabic = imagecreatefromstring(CardPicture::stamps(self::LOOK, 1, 5, 750, 288));
        $english = imagecreatefromstring(CardPicture::stamps(self::LOOK, 1, 5, 750, 288, fromRight: false));

        // The edge of the outermost stamp, beside the drawing inside it.
        $this->assertSame(self::LOOK['foreground'], $this->colourAt($arabic, 750 - 40, 144));
        $this->assertSame(self::LOOK['background'], $this->colourAt($arabic, 45, 144));
        $this->assertSame(self::LOOK['foreground'], $this->colourAt($english, 40, 144));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function cardLengths(): array
    {
        return ['the shortest' => [2], 'one row' => [6], 'two rows' => [7], 'three rows' => [15], 'the longest' => [30]];
    }

    #[DataProvider('cardLengths')]
    public function test_every_length_of_card_fits_in_the_picture(int $required): void
    {
        $picture = imagecreatefromstring(CardPicture::stamps(self::LOOK, $required, $required, 750, 288));

        $edges = [];
        foreach (range(0, 749) as $x) {
            $edges[] = $this->colourAt($picture, $x, 0);
            $edges[] = $this->colourAt($picture, $x, 287);
        }
        foreach (range(0, 287) as $y) {
            $edges[] = $this->colourAt($picture, 0, $y);
            $edges[] = $this->colourAt($picture, 749, $y);
        }

        $this->assertSame([self::LOOK['background']], array_values(array_unique($edges)));
    }

    public function test_every_stamp_icon_a_shop_can_choose_has_its_drawing(): void
    {
        $plain = CardPicture::logo([...self::LOOK, 'icon' => 'coffee'], null, 100);

        foreach (array_diff(StampIcon::keys(), ['coffee']) as $icon) {
            $this->assertNotSame($plain, CardPicture::logo([...self::LOOK, 'icon' => $icon], null, 100), $icon);
        }
    }

    public function test_the_shops_own_logo_is_used_when_there_is_one(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->image('logo.jpg', 400, 200)->store(Merchant::LOGO_FOLDER, 'local');
        $program = LoyaltyProgram::factory()->for(Merchant::factory()->create(['logo_path' => $path]))->create();

        $picture = $this->get(CardPicture::logoUrl($program))->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();

        $this->assertNotSame($picture, CardPicture::logo($program->look(), null, 660));
        $this->assertSame([660, 660], array_slice(getimagesizefromstring($picture), 0, 2));
    }

    public function test_a_logo_too_large_to_open_is_left_out(): void
    {
        // Says that it is 20,000 by 20,000 points, which would need more memory than the server has.
        $enormous = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNC5', 20000, 20000, 8, 6, 0, 0, 0).pack('N', 0);

        $this->assertSame(CardPicture::logo(self::LOOK, null, 100), CardPicture::logo(self::LOOK, $enormous, 100));
    }

    public function test_google_gets_the_stamps_from_an_address_that_only_this_site_can_make(): void
    {
        config(['app.url' => 'https://cards.example.com']);
        $card = LoyaltyCard::factory()->withStamps(3)->create();

        $address = CardPicture::stampsUrl($card);

        $this->assertStringStartsWith('https://cards.example.com/', $address);
        $this->assertStringNotContainsString($card->code, $address);
        $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(str_replace('stamps=3', 'stamps=4', $address))->assertForbidden();
    }

    public function test_google_can_fetch_the_pictures_of_a_busy_shop_within_a_minute(): void
    {
        $address = CardPicture::stampsUrl(LoyaltyCard::factory()->create());

        // Pages allow 60 visits a minute, which is plenty for a person.
        foreach (range(1, 61) as $visit) {
            $this->get($address)->assertOk();
        }
    }
}
