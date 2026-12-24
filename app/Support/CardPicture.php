<?php

namespace App\Support;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use GdImage;
use Illuminate\Support\Facades\URL;

/**
 * The pictures inside wallet cards: the stamps and the shop's logo, drawn like the card on the
 * site. Wallets take pictures only as files, so they are put together here from the black shapes
 * in resources/wallet/stamps, which were made from the site's own stamp icons.
 *
 * @phpstan-type Look array{background: string, foreground: string, label: string, icon: string}
 */
final class CardPicture
{
    /** The space between two stamps, as a part of a stamp. */
    private const GAP = 0.16;

    /** A picture with more points than this may not fit in the memory of a small server. */
    private const LARGEST_LOGO = 16_000_000;

    /**
     * Whether the server can draw. Without it, wallet cards show the same words but no stamps.
     */
    public static function isPossible(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagecreatefrompng');
    }

    /**
     * Rows of equal length, so no stamp is left alone on the last one.
     */
    public static function columns(int $required): int
    {
        return (int) ceil($required / match (true) {
            $required <= 6 => 1,
            $required <= 14 => 2,
            default => 3,
        });
    }

    /**
     * The stamps on the colour of the card, as a PNG file.
     *
     * @param  Look  $look
     */
    public static function stamps(array $look, int $stamps, int $required, int $width, int $height, bool $fromRight = true): string
    {
        $columns = self::columns($required);
        $rows = (int) ceil($required / $columns);
        $isDense = $columns > 6;

        $size = (int) min(
            $width * 0.92 / ($columns + ($columns - 1) * self::GAP),
            $height * 0.84 / ($rows + ($rows - 1) * self::GAP),
            $height / 2,
        );
        $across = $columns === 1 ? 0 : min($size * 1.5, ($width * 0.92 - $size) / ($columns - 1));
        $down = $size * (1 + self::GAP);
        $left = ($width - $size - $across * ($columns - 1)) / 2;
        $top = ($height - $size - $down * ($rows - 1)) / 2;

        $ring = self::mix(Contrast::readable($look['label'], $look['background'], 3.0), $look['background'], 0.6);
        $full = self::stamp($size, $look['background'], 'disc', $look['foreground']);
        self::place($full, $look['icon'], self::onStamp($look), $size * ($isDense ? 0.62 : 0.58));
        $empty = self::stamp($size, $look['background'], 'ring', $ring);
        $last = self::stamp($size, $look['background'], 'ring', $ring);
        self::place($last, 'gift', Contrast::readable($look['label'], $look['background']), $size * ($isDense ? 0.56 : 0.48));

        $picture = self::canvas($width, $height, $look['background']);

        for ($i = 0; $i < $required; $i++) {
            $column = $fromRight ? $columns - 1 - $i % $columns : $i % $columns;

            imagecopy(
                $picture,
                match (true) {
                    $i < $stamps => $full,
                    $i === $required - 1 => $last,
                    default => $empty,
                },
                (int) round($left + $across * $column),
                (int) round($top + $down * intdiv($i, $columns)),
                0,
                0,
                $size,
                $size,
            );
        }

        return self::png($picture);
    }

    /**
     * The shop's logo, or the stamp icon in the colours of the card when there is none, as a square
     * PNG file.
     *
     * @param  Look  $look
     */
    public static function logo(array $look, ?string $file, int $size, bool $isRounded = false): string
    {
        $picture = self::canvas($size, $size, $look['foreground']);
        $logo = $file === null ? null : self::open($file);

        if ($logo === null) {
            self::place($picture, $look['icon'], self::onStamp($look), $size * 0.55);
        } else {
            $side = min(imagesx($logo), imagesy($logo));
            imagecopyresampled(
                $picture,
                $logo,
                0,
                0,
                intdiv(imagesx($logo) - $side, 2),
                intdiv(imagesy($logo) - $side, 2),
                $size,
                $size,
                $side,
                $side,
            );
        }

        if ($isRounded) {
            self::round($picture);
        }

        return self::png($picture);
    }

    /**
     * Where Google finds the stamps of this card. The address holds the whole picture, and it is
     * signed so that nobody can have others drawn.
     */
    public static function stampsUrl(LoyaltyCard $card): string
    {
        return self::address('pictures.stamps', [
            ...$card->loyaltyProgram->look(),
            'stamps' => $card->stamps,
            'required' => $card->loyaltyProgram->stamps_required,
        ]);
    }

    /**
     * Where Google finds the logo of the shop.
     */
    public static function logoUrl(LoyaltyProgram $program): string
    {
        $shop = $program->merchant;

        return self::address('pictures.logo', [
            ...$program->look(),
            'shop' => $shop->slug,
            'v' => $shop->logo_path === null ? null : substr(md5($shop->logo_path), 0, 8),
        ]);
    }

    /**
     * @param  array<string, string|int|null>  $picture
     */
    private static function address(string $route, array $picture): string
    {
        return rtrim((string) config('app.url'), '/').URL::signedRoute($route, $picture, absolute: false);
    }

    /**
     * @param  Look  $look
     */
    private static function onStamp(array $look): string
    {
        return Contrast::readable($look['background'], $look['foreground'], 3.0);
    }

    private static function stamp(int $size, string $background, string $shape, string $colour): GdImage
    {
        $stamp = self::canvas($size, $size, $background);
        self::place($stamp, $shape, $colour, $size);

        return $stamp;
    }

    /**
     * Puts one of the shapes in the middle of a square picture, in this colour.
     */
    private static function place(GdImage $picture, string $shape, string $colour, float $size): void
    {
        $drawing = imagecreatefrompng(resource_path("wallet/stamps/{$shape}.png"));
        imagealphablending($drawing, false);
        imagefilter($drawing, IMG_FILTER_COLORIZE, ...self::parts($colour));

        $size = (int) round($size);
        $start = intdiv(imagesx($picture) - $size, 2);
        imagecopyresampled($picture, $drawing, $start, $start, 0, 0, $size, $size, imagesx($drawing), imagesy($drawing));
    }

    /**
     * Makes the corners see-through, so the logo looks as it does on the site.
     */
    private static function round(GdImage $picture): void
    {
        $size = imagesx($picture);
        $radius = $size * 0.3;
        imagealphablending($picture, false);
        imagesavealpha($picture, true);

        for ($x = 0; $x < $radius; $x++) {
            for ($y = 0; $y < $radius; $y++) {
                $outside = min(1, max(0, hypot($radius - $x - 0.5, $radius - $y - 0.5) - $radius + 0.5));

                if ($outside <= 0) {
                    continue;
                }

                foreach ([[$x, $y], [$size - 1 - $x, $y], [$x, $size - 1 - $y], [$size - 1 - $x, $size - 1 - $y]] as [$column, $row]) {
                    imagesetpixel($picture, $column, $row, imagecolorat($picture, $column, $row) | (int) round(127 * $outside) << 24);
                }
            }
        }
    }

    /**
     * Reads the logo a shop uploaded, or returns null when it cannot be read.
     */
    private static function open(string $file): ?GdImage
    {
        [$width, $height] = @getimagesizefromstring($file) ?: [0, 0];

        if ($width * $height > self::LARGEST_LOGO) {
            return null;
        }

        return @imagecreatefromstring($file) ?: null;
    }

    private static function canvas(int $width, int $height, string $colour): GdImage
    {
        $picture = imagecreatetruecolor($width, $height);
        imagefill($picture, 0, 0, imagecolorallocate($picture, ...self::parts($colour)));

        return $picture;
    }

    private static function mix(string $colour, string $with, float $share): string
    {
        $mixed = array_map(
            fn (int $a, int $b): int => (int) round($a * $share + $b * (1 - $share)),
            self::parts($colour),
            self::parts($with),
        );

        return vsprintf('#%02X%02X%02X', $mixed);
    }

    /**
     * @return array{int, int, int} red, green and blue
     */
    private static function parts(string $hex): array
    {
        return sscanf($hex, '#%02x%02x%02x');
    }

    private static function png(GdImage $picture): string
    {
        ob_start();
        imagepng($picture);

        return (string) ob_get_clean();
    }
}
