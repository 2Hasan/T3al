<?php

namespace App\Support;

/**
 * The brand outside the stylesheets: the colour scales the Filament panels draw with, and
 * the pictures of the logo. The colours repeat the values in resources/css/brand-tokens.css,
 * which is where the design system is defined.
 */
final class Brand
{
    public const FONT = 'Readex Pro';

    /**
     * Goes up by one each time the logo is redrawn.
     */
    private const LOGO_VERSION = 2;

    public const MINT = [
        50 => '#EFFAF4',
        100 => '#DCF4E7',
        200 => '#BEE9D1',
        300 => '#95D9B4',
        400 => '#63C192',
        500 => '#38A475',
        600 => '#1F855B',
        700 => '#196B4A',
        800 => '#16553D',
        900 => '#134533',
        950 => '#0A2A1E',
    ];

    public const GRAY = [
        50 => '#F3F8F5',
        100 => '#E8F0EB',
        200 => '#DAE6DF',
        300 => '#C2D3CA',
        400 => '#8CA397',
        500 => '#5F766A',
        600 => '#4F6459',
        700 => '#3B4D44',
        800 => '#243830',
        900 => '#12221B',
        950 => '#0B1712',
    ];

    public const AMBER = [
        50 => '#FFFAEE',
        100 => '#FEF3D9',
        200 => '#FBE3AE',
        300 => '#F8CE7C',
        400 => '#F6B94B',
        500 => '#DB9420',
        600 => '#A96A07',
        700 => '#8A5400',
        800 => '#7A4A00',
        900 => '#5C3900',
        950 => '#3A2400',
    ];

    public const RED = [
        50 => '#FEF5F4',
        100 => '#FDECEA',
        200 => '#F9D3CF',
        300 => '#F3ABA4',
        400 => '#E67C72',
        500 => '#D9574C',
        600 => '#C23A30',
        700 => '#9F2A22',
        800 => '#83251F',
        900 => '#6C231E',
        950 => '#40201C',
    ];

    public const BLUE = [
        50 => '#F4F8FE',
        100 => '#E8F0FD',
        200 => '#CBDDFA',
        300 => '#A2C1F5',
        400 => '#6E9CEC',
        500 => '#4279DD',
        600 => '#2F62BF',
        700 => '#25509B',
        800 => '#21437E',
        900 => '#1E3866',
        950 => '#152442',
    ];

    /**
     * The address of a picture of the logo in the public folder. It carries the logo's version, so
     * browsers, chat apps and mail programs that kept the previous picture ask for the new one.
     */
    public static function picture(string $path): string
    {
        return asset($path).'?v='.self::LOGO_VERSION;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function panelColors(): array
    {
        return [
            'primary' => self::MINT,
            'success' => self::MINT,
            'gray' => self::GRAY,
            'warning' => self::AMBER,
            'danger' => self::RED,
            'info' => self::BLUE,
        ];
    }
}
